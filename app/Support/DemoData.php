<?php

namespace App\Support;

use App\Enums\KondisiInventaris;
use App\Enums\Peran;
use App\Enums\StatusInventaris;
use App\Enums\StatusPeminjaman;
use App\Models\Inventaris;
use App\Models\JenisInventaris;
use App\Models\Peminjaman;
use App\Models\UnitKerja;
use App\Models\User;
use App\Notifications\PeminjamanStatusNotification;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Seeders\InventarisSeeder;
use Database\Seeders\PeminjamanSeeder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Akses data untuk halaman: inventaris, peminjaman, dan notifikasi.
 *
 * Inventaris dan peminjaman dibaca/ditulis ke database dan dikembalikan sebagai array dengan bentuk
 * yang sama seperti pada tahap prototipe, sehingga halaman tidak perlu diubah.
 *
 * Notifikasi disimpan permanen melalui Laravel Database Notifications dan dibatasi per pengguna.
 */
final class DemoData
{
    /** Menit sebelum jadwal kembali saat pengingat pengembalian dikirim kepada peminjam. */
    public const MENIT_PENGINGAT = 60;

    // ------------------------------------------------------------------ Referensi

    /**
     * Nama jenis inventaris dari database.
     *
     * @return list<string>
     */
    public static function jenis(): array
    {
        return array_values(JenisInventaris::query()->orderBy('id')->get()->map(fn (JenisInventaris $jenis): string => $jenis->nama)->all());
    }

    /**
     * Nama unit kerja dari database, urut sesuai struktur organisasi.
     *
     * @return list<string>
     */
    public static function unitKerja(): array
    {
        return array_values(UnitKerja::query()->orderBy('id')->get()->map(fn (UnitKerja $unit): string => $unit->nama)->all());
    }

    /**
     * @return list<string>
     */
    public static function jabatan(): array
    {
        return ['Kepala Kantor', 'Kepala Bagian', 'Kepala Bidang', 'Kepala Subbagian', 'Kepala Seksi', 'Pengelola Inventaris', 'Staf Pelaksana'];
    }

    /**
     * @return list<string>
     */
    public static function kondisi(): array
    {
        return array_map(fn (KondisiInventaris $kondisi): string => $kondisi->label(), KondisiInventaris::cases());
    }

    // ------------------------------------------------------------------ Inventaris

    /**
     * Inventaris aktif (atau seluruhnya bila $termasukNonaktif) dari database, diindeks berdasarkan id.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function inventaris(bool $termasukNonaktif = false): Collection
    {
        $semua = [];
        $query = Inventaris::query()->with('jenis')->orderBy('id');

        foreach (($termasukNonaktif ? $query : $query->aktif())->get() as $inventaris) {
            $semua[$inventaris->id] = $inventaris->keBaris();
        }

        return self::koleksi($semua);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function inventarisById(?int $id): ?array
    {
        return $id ? Inventaris::query()->with('jenis')->find($id)?->keBaris() : null;
    }

    /**
     * Perbarui jumlah, kondisi, dan status inventaris dari hasil penyerahan/pengembalian.
     *
     * @param  array{jumlah_total?: int, jumlah_tidak_layak?: int, kondisi?: string, status?: string}  $data
     */
    public static function perbaruiInventaris(int $id, array $data): void
    {
        $inventaris = Inventaris::query()->findOrFail($id);

        if (isset($data['jumlah_total'])) {
            $inventaris->jumlah_total = $data['jumlah_total'];
        }

        if (isset($data['jumlah_tidak_layak'])) {
            $inventaris->jumlah_tidak_layak = $data['jumlah_tidak_layak'];
        }

        if (isset($data['kondisi'])) {
            $inventaris->kondisi = KondisiInventaris::dariLabel($data['kondisi']);
        }

        if (isset($data['status'])) {
            $inventaris->status = StatusInventaris::dariLabel($data['status']);
        }

        $inventaris->save();
    }

    // ------------------------------------------------------------------ Peminjaman

    /** Relasi yang dibutuhkan Peminjaman::keBaris(). */
    private const RELASI = ['pemohon', 'unitKerja', 'inventaris.jenis', 'pemutus', 'petugasSerah', 'petugasKembali'];

    /** Kunci data dari halaman yang namanya berbeda dengan kolom tabel peminjaman. */
    private const KOLOM = [
        'diajukan' => 'diajukan_pada',
        'keputusan' => 'keputusan_pada',
        'diserahkan' => 'diserahkan_pada',
        'dikembalikan' => 'dikembalikan_pada',
    ];

    /**
     * Seluruh pengajuan, terbaru lebih dulu.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function peminjaman(): Collection
    {
        return self::keBaris(Peminjaman::query()->with(self::RELASI)->orderByDesc('nomor')->get());
    }

    /**
     * Pengajuan milik pengguna yang login.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function peminjamanSaya(): Collection
    {
        return self::keBaris(Peminjaman::query()->with(self::RELASI)->where('pemohon_id', self::idSaya())->orderByDesc('nomor')->get());
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function peminjamanByNomor(string $nomor): ?array
    {
        return Peminjaman::query()->with(self::RELASI)->firstWhere('nomor', $nomor)?->keBaris(self::idSaya());
    }

    /**
     * Simpan pengajuan baru milik pengguna yang login. Mengembalikan nomor pengajuan.
     *
     * @param  array{inventaris_id: int, jumlah: int, mulai: CarbonInterface, selesai: CarbonInterface, kegiatan: string, keperluan: string}  $data
     */
    public static function tambahPengajuan(array $data): string
    {
        $pengguna = auth()->user();
        abort_unless($pengguna instanceof User, 403);

        $nomor = DB::transaction(function () use ($data, $pengguna): string {
            $peminjaman = Peminjaman::query()->create($data + [
                'nomor' => Peminjaman::nomorBerikutnya(),
                'pemohon_id' => $pengguna->id,
                'unit_kerja_id' => $pengguna->unit_kerja_id,
                'status' => StatusPeminjaman::Menunggu,
                'diajukan_pada' => now(),
            ]);
            $peminjaman->catatRiwayat($pengguna->id);

            return $peminjaman->nomor;
        });

        $peminjaman = Peminjaman::query()->with('inventaris')->where('nomor', $nomor)->firstOrFail();

        self::kirimNotifikasi(
            self::semuaAtasan(),
            new PeminjamanStatusNotification(
                'Pengajuan baru menunggu persetujuan',
                "Pengajuan {$nomor} ({$peminjaman->inventaris->nama}) dari {$pengguna->name} perlu diperiksa dan diputuskan.",
                $nomor,
                'persetujuan.index',
                ['pilih' => $nomor],
            ),
        );

        return $nomor;
    }

    /**
     * Ubah sebagian kolom sebuah pengajuan. Perubahan status dicatat ke riwayat atas nama pengguna yang login.
     *
     * @param  array<string, mixed>  $data
     */
    public static function ubahPeminjaman(string $nomor, array $data): void
    {
        $peminjaman = Peminjaman::query()->where('nomor', $nomor)->firstOrFail();
        $saya = self::idSaya();

        foreach ($data as $kunci => $nilai) {
            match ($kunci) {
                'petugas_serah' => $peminjaman->petugas_serah_id = $saya,
                'petugas_kembali' => $peminjaman->petugas_kembali_id = $saya,
                'kondisi_serah', 'kondisi_kembali' => $peminjaman->{$kunci} = is_string($nilai) ? KondisiInventaris::dariLabel($nilai) : null,
                default => $peminjaman->{self::KOLOM[$kunci] ?? $kunci} = $nilai,
            };
        }

        // Pemutus dicatat saat Atasan memberi keputusan; dikosongkan lagi saat diajukan ulang.
        if (array_key_exists('keputusan', $data)) {
            $peminjaman->diputus_oleh_id = $data['keputusan'] === null ? null : $saya;

            if ($data['keputusan'] === null) {
                $peminjaman->catatan_keputusan = null;
            }
        }

        $statusBaru = $peminjaman->status;
        $statusBerubah = DB::transaction(function () use ($peminjaman, $saya): bool {
            $statusBerubah = $peminjaman->isDirty('status');
            $peminjaman->save();

            if ($statusBerubah) {
                $peminjaman->catatRiwayat($saya, $peminjaman->alasan ?? $peminjaman->catatan_keputusan);
            }

            return $statusBerubah;
        });

        if ($statusBerubah) {
            $peminjaman->refresh();
            self::kirimNotifikasiPerubahanStatus($peminjaman, $statusBaru);
        }
    }

    /**
     * Peminjaman berstatus pengunci jadwal yang beririsan dengan rentang waktu (SKPL aturan bisnis 4).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function beririsan(int $inventarisId, CarbonInterface $mulai, CarbonInterface $selesai, ?string $kecualiNomor = null): Collection
    {
        return self::keBaris(Peminjaman::query()->with(self::RELASI)->beririsan($inventarisId, $mulai, $selesai, $kecualiNomor)->get());
    }

    /**
     * Jumlah unit yang masih dapat dipinjam pada rentang waktu tertentu (SKPL aturan bisnis 3 & 4).
     */
    public static function tersedia(int $inventarisId, CarbonInterface $mulai, CarbonInterface $selesai, ?string $kecualiNomor = null): int
    {
        $inventaris = Inventaris::query()->find($inventarisId);

        if (! $inventaris || ! $inventaris->aktif) {
            return 0;
        }

        $terpakai = (int) Peminjaman::query()->beririsan($inventarisId, $mulai, $selesai, $kecualiNomor)->sum('jumlah');

        return max(0, $inventaris->jumlahLayak() - $terpakai);
    }

    /**
     * Setujui pengajuan bila stok masih cukup. Inventaris dikunci selama pengecekan agar dua persetujuan
     * yang bersamaan tidak memakai unit yang sama (SKPL aturan bisnis 5).
     *
     * @return int|null null bila berhasil; sisa stok bila tidak mencukupi
     */
    public static function setujuiPengajuan(string $nomor, ?string $catatan): ?int
    {
        return DB::transaction(function () use ($nomor, $catatan): ?int {
            $p = Peminjaman::query()->where('nomor', $nomor)->lockForUpdate()->firstOrFail();
            Inventaris::query()->whereKey($p->inventaris_id)->lockForUpdate()->first();

            $sisa = self::tersedia($p->inventaris_id, $p->mulai, $p->selesai, $p->nomor);

            if ($sisa < $p->jumlah) {
                return $sisa;
            }

            self::ubahPeminjaman($nomor, [
                'status' => StatusPeminjaman::Disetujui,
                'keputusan' => CarbonImmutable::now(),
                'catatan_keputusan' => $catatan,
            ]);

            return null;
        });
    }

    /**
     * Geser jadwal atau ganti unit pengajuan Disetujui sesuai kesepakatan dengan pemohon (SKPL aturan bisnis 9).
     * Stok pada jadwal/unit baru diperiksa ulang sambil mengunci inventaris tujuan.
     *
     * @return int|null null bila berhasil; sisa stok pada jadwal/unit baru bila tidak mencukupi
     */
    public static function ubahJadwalAtauUnit(string $nomor, int $inventarisId, CarbonInterface $mulai, CarbonInterface $selesai, string $alasan): ?int
    {
        $hasil = DB::transaction(function () use ($nomor, $inventarisId, $mulai, $selesai, $alasan): ?int {
            $peminjaman = Peminjaman::query()->with('inventaris')->where('nomor', $nomor)->lockForUpdate()->firstOrFail();
            abort_unless($peminjaman->status === StatusPeminjaman::Disetujui, 409);
            Inventaris::query()->whereKey($inventarisId)->lockForUpdate()->first();

            $sisa = self::tersedia($inventarisId, $mulai, $selesai, $nomor);

            if ($sisa < $peminjaman->jumlah) {
                return $sisa;
            }

            $peminjaman->fill(['inventaris_id' => $inventarisId, 'mulai' => $mulai, 'selesai' => $selesai])->save();
            $peminjaman->catatRiwayat(self::idSaya(), 'Jadwal/unit diubah Pengelola Inventaris: '.$alasan);

            return null;
        });

        if ($hasil === null) {
            $peminjaman = Peminjaman::query()->with(['pemohon', 'inventaris'])->where('nomor', $nomor)->firstOrFail();

            self::kirimNotifikasi(
                [$peminjaman->pemohon],
                new PeminjamanStatusNotification(
                    'Jadwal atau unit peminjaman diubah',
                    "Pengajuan {$nomor} kini memakai {$peminjaman->inventaris->nama} pada "
                        .$peminjaman->mulai->translatedFormat('d M Y, H.i').' – '.$peminjaman->selesai->translatedFormat('d M Y, H.i')
                        .". Alasan: {$alasan}",
                    $nomor,
                    'peminjaman.show',
                    ['nomor' => $nomor],
                ),
            );
        }

        return $hasil;
    }

    /**
     * Pemantauan otomatis (SKPL aturan bisnis 8 & 9, kebutuhan 13):
     * - peminjaman yang melewati jadwal kembali ditandai Terlambat, lalu peminjam dan Pengelola diperingatkan;
     * - pengajuan Disetujui berikutnya yang stoknya tidak lagi cukup karena keterlambatan itu diberi tahu;
     * - peminjam diingatkan sekali menjelang jadwal kembali.
     *
     * @return array{terlambat: int, terdampak: int, diingatkan: int}
     */
    public static function pantauPeminjaman(): array
    {
        $sekarang = CarbonImmutable::now();
        $hasil = ['terlambat' => 0, 'terdampak' => 0, 'diingatkan' => 0];

        $lewatJadwal = Peminjaman::query()
            ->where('status', StatusPeminjaman::SedangDipinjam->value)
            ->where('selesai', '<=', $sekarang)
            ->pluck('nomor');

        foreach ($lewatJadwal as $nomor) {
            $peminjaman = DB::transaction(function () use ($nomor): ?Peminjaman {
                $peminjaman = Peminjaman::query()->where('nomor', $nomor)->lockForUpdate()->first();

                if ($peminjaman?->status !== StatusPeminjaman::SedangDipinjam) {
                    return null;
                }

                $peminjaman->update(['status' => StatusPeminjaman::Terlambat]);
                $peminjaman->catatRiwayat(null, 'Ditandai otomatis oleh sistem: melewati jadwal kembali.');

                return $peminjaman;
            });

            if ($peminjaman === null) {
                continue;
            }

            $hasil['terlambat']++;
            self::kirimNotifikasiPerubahanStatus($peminjaman, StatusPeminjaman::Terlambat);
            $hasil['terdampak'] += self::beriTahuPeminjamBerikutnya($peminjaman);
        }

        $menjelangKembali = Peminjaman::query()
            ->with(['pemohon', 'inventaris'])
            ->where('status', StatusPeminjaman::SedangDipinjam->value)
            ->whereNull('pengingat_dikirim_pada')
            ->where('selesai', '>', $sekarang)
            ->where('selesai', '<=', $sekarang->addMinutes(self::MENIT_PENGINGAT))
            ->get();

        foreach ($menjelangKembali as $peminjaman) {
            $peminjaman->update(['pengingat_dikirim_pada' => $sekarang]);
            $hasil['diingatkan']++;

            self::kirimNotifikasi(
                [$peminjaman->pemohon],
                new PeminjamanStatusNotification(
                    'Pengingat pengembalian',
                    "{$peminjaman->inventaris->nama} untuk pengajuan {$peminjaman->nomor} dijadwalkan kembali pada "
                        .$peminjaman->selesai->translatedFormat('d M Y, H.i').'. Mohon kembalikan tepat waktu.',
                    $peminjaman->nomor,
                    'peminjaman.show',
                    ['nomor' => $peminjaman->nomor],
                ),
            );
        }

        return $hasil;
    }

    /**
     * Pengingat yang dikirim Pengelola dari halaman Pemantauan Keterlambatan (SKPL Tabel 4.14).
     * Untuk peminjaman terlambat, pemohon berikutnya yang jadwalnya terdampak juga diberi tahu.
     * Mengembalikan jumlah pengajuan terdampak yang diberi tahu.
     */
    public static function kirimPengingatManual(string $nomor): int
    {
        $peminjaman = Peminjaman::query()->with(['pemohon', 'inventaris'])->where('nomor', $nomor)->firstOrFail();
        $terlambat = $peminjaman->status === StatusPeminjaman::Terlambat;
        abort_unless($terlambat || $peminjaman->status === StatusPeminjaman::SedangDipinjam, 409);

        $jadwal = $peminjaman->selesai->translatedFormat('d M Y, H.i');

        self::kirimNotifikasi(
            [$peminjaman->pemohon],
            new PeminjamanStatusNotification(
                $terlambat ? 'Peringatan keterlambatan pengembalian' : 'Pengingat pengembalian',
                $terlambat
                    ? "{$peminjaman->inventaris->nama} untuk pengajuan {$nomor} seharusnya dikembalikan pada {$jadwal}. Segera kembalikan kepada Pengelola Inventaris."
                    : "{$peminjaman->inventaris->nama} untuk pengajuan {$nomor} dijadwalkan kembali pada {$jadwal}. Mohon kembalikan tepat waktu.",
                $nomor,
                'peminjaman.show',
                ['nomor' => $nomor],
            ),
        );

        return $terlambat ? self::beriTahuPeminjamBerikutnya($peminjaman) : 0;
    }

    /**
     * Beri tahu pemohon dan Pengelola atas pengajuan Disetujui yang stoknya tidak lagi cukup akibat keterlambatan.
     * Mengembalikan jumlah pengajuan yang terdampak.
     */
    private static function beriTahuPeminjamBerikutnya(Peminjaman $terlambat): int
    {
        $terlambat->loadMissing('inventaris');
        $pengelola = User::query()->where('peran', Peran::Pengelola->value)->get();
        $terdampak = 0;

        $berikutnya = Peminjaman::query()
            ->with('pemohon')
            ->where('inventaris_id', $terlambat->inventaris_id)
            ->where('status', StatusPeminjaman::Disetujui->value)
            ->where('mulai', '>=', $terlambat->mulai)
            ->orderBy('mulai')
            ->get();

        foreach ($berikutnya as $peminjaman) {
            if (self::tersedia($peminjaman->inventaris_id, $peminjaman->mulai, $peminjaman->selesai, $peminjaman->nomor) >= $peminjaman->jumlah) {
                continue;
            }

            $terdampak++;
            $jadwal = $peminjaman->mulai->translatedFormat('d M Y, H.i');

            self::kirimNotifikasi(
                [$peminjaman->pemohon],
                new PeminjamanStatusNotification(
                    'Jadwal peminjaman terdampak keterlambatan',
                    "{$terlambat->inventaris->nama} untuk pengajuan {$peminjaman->nomor} ({$jadwal}) belum dikembalikan peminjam sebelumnya. "
                        .'Pengelola Inventaris akan menghubungi Anda untuk menggeser jadwal atau mengganti unit.',
                    $peminjaman->nomor,
                    'peminjaman.show',
                    ['nomor' => $peminjaman->nomor],
                ),
            );
            self::kirimNotifikasi(
                $pengelola->reject(fn (User $user): bool => $user->is($peminjaman->pemohon)),
                new PeminjamanStatusNotification(
                    'Pengajuan terdampak keterlambatan',
                    "Stok untuk pengajuan {$peminjaman->nomor} ({$jadwal}) tidak mencukupi karena {$terlambat->nomor} terlambat. "
                        .'Geser jadwal atau ganti unit sesuai kesepakatan dengan pemohon.',
                    $peminjaman->nomor,
                    'penyerahan.index',
                    ['pilih' => $peminjaman->nomor],
                ),
            );
        }

        return $terdampak;
    }

    /**
     * @param  EloquentCollection<int, Peminjaman>  $daftar
     * @return Collection<int, array<string, mixed>>
     */
    private static function keBaris(EloquentCollection $daftar): Collection
    {
        $saya = self::idSaya();
        $baris = [];

        foreach ($daftar as $peminjaman) {
            $baris[] = $peminjaman->keBaris($saya);
        }

        return self::koleksi($baris);
    }

    // ------------------------------------------------------------------ Notifikasi

    /**
     * Notifikasi database milik pengguna yang sedang login.
     *
     * @return Collection<int, array{id: string, judul: string, pesan: string, nomor: string, url: string, waktu: CarbonImmutable, dibaca: bool}>
     */
    public static function notifikasi(): Collection
    {
        $pengguna = auth()->user();

        if (! $pengguna instanceof User) {
            return collect();
        }

        return $pengguna->notifications()
            ->latest()
            ->get()
            ->map(fn ($notifikasi): array => [
                'id' => (string) $notifikasi->id,
                'judul' => (string) ($notifikasi->data['judul'] ?? 'Notifikasi'),
                'pesan' => (string) ($notifikasi->data['pesan'] ?? ''),
                'nomor' => (string) ($notifikasi->data['nomor'] ?? ''),
                'url' => (string) ($notifikasi->data['url'] ?? route('peminjaman.index')),
                'waktu' => CarbonImmutable::parse($notifikasi->created_at),
                'dibaca' => $notifikasi->read_at !== null,
            ])
            ->values();
    }

    /**
     * Atasan/Kabag aktif. Setiap Atasan berwenang memutus semua pengajuan, sehingga semuanya diberi tahu.
     *
     * @return EloquentCollection<int, User>
     */
    private static function semuaAtasan(): EloquentCollection
    {
        return User::query()->where('peran', Peran::Atasan->value)->where('aktif', true)->get();
    }

    /**
     * @param  iterable<User>  $penerima
     */
    private static function kirimNotifikasi(iterable $penerima, PeminjamanStatusNotification $notifikasi): void
    {
        $isDemo = Peminjaman::query()
            ->where('nomor', $notifikasi->nomor)
            ->value('is_demo');

        $notifikasi->tandaiSebagaiDemo($isDemo === true || $isDemo === 1);

        foreach ($penerima as $pengguna) {
            $pengguna->notify($notifikasi);
        }
    }

    /**
     * Kirim pemberitahuan ke penerima berdasarkan perubahan status peminjaman.
     */
    private static function kirimNotifikasiPerubahanStatus(Peminjaman $peminjaman, StatusPeminjaman $status): void
    {
        $peminjaman->loadMissing(['pemohon', 'inventaris']);
        $pemohon = $peminjaman->pemohon;
        $nomor = $peminjaman->nomor;
        $namaInventaris = $peminjaman->inventaris->nama;
        $pengelola = User::query()->where('peran', Peran::Pengelola->value)->get();

        switch ($status) {
            case StatusPeminjaman::Menunggu:
                self::kirimNotifikasi(
                    self::semuaAtasan(),
                    new PeminjamanStatusNotification(
                        'Pengajuan ulang menunggu persetujuan',
                        "Pengajuan {$nomor} ({$namaInventaris}) diajukan ulang oleh {$pemohon->name} dan perlu diperiksa.",
                        $nomor,
                        'persetujuan.index',
                        ['pilih' => $nomor],
                    ),
                );
                break;

            case StatusPeminjaman::Disetujui:
                self::kirimNotifikasi(
                    [$pemohon],
                    new PeminjamanStatusNotification(
                        'Pengajuan disetujui',
                        "Pengajuan {$nomor} ({$namaInventaris}) telah disetujui Atasan/Kabag.",
                        $nomor,
                        'peminjaman.show',
                        ['nomor' => $nomor],
                    ),
                );
                self::kirimNotifikasi(
                    $pengelola->reject(fn (User $user): bool => $user->is($pemohon)),
                    new PeminjamanStatusNotification(
                        'Pengajuan siap diserahkan',
                        "Pengajuan {$nomor} ({$namaInventaris}) telah disetujui dan perlu disiapkan untuk penyerahan.",
                        $nomor,
                        'penyerahan.index',
                        ['pilih' => $nomor],
                    ),
                );
                break;

            case StatusPeminjaman::Ditolak:
                self::kirimNotifikasi(
                    [$pemohon],
                    new PeminjamanStatusNotification(
                        'Pengajuan ditolak',
                        "Pengajuan {$nomor} ({$namaInventaris}) ditolak. Alasan: ".($peminjaman->alasan ?? 'Tidak ada keterangan.'),
                        $nomor,
                        'peminjaman.show',
                        ['nomor' => $nomor],
                    ),
                );
                break;

            case StatusPeminjaman::Dibatalkan:
                if ($peminjaman->dibatalkan_oleh === 'Pengelola Inventaris') {
                    self::kirimNotifikasi(
                        [$pemohon],
                        new PeminjamanStatusNotification(
                            'Pengajuan dibatalkan oleh Pengelola',
                            "Pengajuan {$nomor} ({$namaInventaris}) dibatalkan. Alasan: ".($peminjaman->alasan ?? 'Tidak ada keterangan.'),
                            $nomor,
                            'peminjaman.show',
                            ['nomor' => $nomor],
                        ),
                    );
                } else {
                    self::kirimNotifikasi(
                        $pengelola->reject(fn (User $user): bool => $user->is($pemohon)),
                        new PeminjamanStatusNotification(
                            'Pengajuan dibatalkan pemohon',
                            "Pemohon {$pemohon->name} membatalkan pengajuan {$nomor} ({$namaInventaris}).",
                            $nomor,
                            'penyerahan.index',
                            ['pilih' => $nomor],
                        ),
                    );
                }
                break;

            case StatusPeminjaman::SedangDipinjam:
                self::kirimNotifikasi(
                    [$pemohon],
                    new PeminjamanStatusNotification(
                        'Inventaris telah diserahkan',
                        "{$namaInventaris} untuk pengajuan {$nomor} telah dicatat diserahkan oleh Pengelola Inventaris.",
                        $nomor,
                        'peminjaman.show',
                        ['nomor' => $nomor],
                    ),
                );
                break;

            case StatusPeminjaman::Terlambat:
                self::kirimNotifikasi(
                    [$pemohon],
                    new PeminjamanStatusNotification(
                        'Peminjaman terlambat',
                        "Pengembalian {$namaInventaris} untuk pengajuan {$nomor} telah melewati batas waktu.",
                        $nomor,
                        'peminjaman.show',
                        ['nomor' => $nomor],
                    ),
                );
                self::kirimNotifikasi(
                    $pengelola->reject(fn (User $user): bool => $user->is($pemohon)),
                    new PeminjamanStatusNotification(
                        'Peminjaman terlambat',
                        "Pengajuan {$nomor} ({$namaInventaris}) belum dikembalikan melewati batas waktu.",
                        $nomor,
                        'pengembalian.index',
                        ['pilih' => $nomor],
                    ),
                );
                break;

            case StatusPeminjaman::Selesai:
                self::kirimNotifikasi(
                    [$pemohon],
                    new PeminjamanStatusNotification(
                        'Pengembalian tercatat',
                        "Pengembalian {$namaInventaris} untuk pengajuan {$nomor} telah dicatat.",
                        $nomor,
                        'peminjaman.show',
                        ['nomor' => $nomor],
                    ),
                );
                break;
        }
    }

    // ------------------------------------------------------------------ Lain-lain

    /**
     * Kembalikan data yang ditandai demo ke kondisi awal. Data peminjaman dan inventaris operasional dipertahankan.
     * Inventaris demo yang sedang dipakai transaksi operasional juga tidak diubah.
     */
    public static function reset(): void
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Peran::wajib(Peran::Pengelola);

        DB::transaction(function (): void {
            DB::table('notifications')->where('data->is_demo', true)->delete();
            Peminjaman::query()->where('is_demo', true)->delete();

            foreach ([InventarisSeeder::class, PeminjamanSeeder::class] as $seeder) {
                app($seeder)->setContainer(app())->__invoke();
            }
        });

    }

    private static function idSaya(): ?int
    {
        $pengguna = auth()->user();

        return $pengguna instanceof User ? $pengguna->id : null;
    }

    /**
     * Unit kerja pengguna yang login (ditampilkan pada form pengajuan dan dicatat pada pengajuan baru).
     */
    public static function unitSaya(): string
    {
        $pengguna = auth()->user();

        return $pengguna instanceof User ? ($pengguna->unitKerja->nama ?? '-') : '-';
    }

    /**
     * Bungkus array baris menjadi Collection dengan tipe yang eksplisit.
     *
     * @template TKunci of array-key
     *
     * @param  array<TKunci, array<string, mixed>>  $baris
     * @return Collection<TKunci, array<string, mixed>>
     */
    private static function koleksi(array $baris): Collection
    {
        return new Collection($baris);
    }
}
