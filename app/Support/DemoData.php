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
 * SEMENTARA: notifikasi masih contoh di sesi sampai Tahap 4 (notifikasi Laravel).
 */
final class DemoData
{
    private const SESI = 'demo';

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

        return DB::transaction(function () use ($data, $pengguna): string {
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

        DB::transaction(function () use ($peminjaman, $saya): void {
            $statusBerubah = $peminjaman->isDirty('status');
            $peminjaman->save();

            if ($statusBerubah) {
                $peminjaman->catatRiwayat($saya, $peminjaman->alasan ?? $peminjaman->catatan_keputusan);
            }
        });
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
     * Notifikasi untuk pengguna yang sedang login.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function notifikasi(): Collection
    {
        $hari = CarbonImmutable::today();
        $dibaca = self::idDibaca();

        $dasar = [
            ['id' => 1, 'judul' => 'Pengajuan terkirim', 'pesan' => 'Pengajuan PGJ-2026-0015 (Laptop Dinas 14 inci) terkirim dan menunggu persetujuan Atasan/Kabag.', 'nomor' => 'PGJ-2026-0015', 'waktu' => $hari->subDay()->setTime(10, 24), 'dibaca' => false],
            ['id' => 2, 'judul' => 'Pengingat pengembalian', 'pesan' => 'Proyektor Epson dijadwalkan kembali hari ini pukul 11.00.', 'nomor' => 'PGJ-2026-0012', 'waktu' => $hari->setTime(7, 0), 'dibaca' => false],
            ['id' => 3, 'judul' => 'Pengajuan disetujui', 'pesan' => 'Pengajuan PGJ-2026-0014 disetujui Atasan. Kendaraan dapat diambil di Pool Kendaraan.', 'nomor' => 'PGJ-2026-0014', 'waktu' => $hari->subDays(2)->setTime(13, 40), 'dibaca' => true],
            ['id' => 4, 'judul' => 'Pengajuan ditolak', 'pesan' => 'Pengajuan PGJ-2026-0010 ditolak. Alasan: jadwal bentrok. Silakan ajukan ulang.', 'nomor' => 'PGJ-2026-0010', 'waktu' => $hari->subDays(5)->setTime(10, 3), 'dibaca' => true],
            ['id' => 5, 'judul' => 'Pengajuan dibatalkan Pengelola', 'pesan' => 'Pengajuan PGJ-2026-0005 dibatalkan karena barang rusak saat diperiksa.', 'nomor' => 'PGJ-2026-0005', 'waktu' => $hari->subDays(16)->setTime(10, 0), 'dibaca' => true],
        ];

        $semua = [];
        foreach ([...$dasar, ...array_values(self::sesi('notifikasi'))] as $n) {
            $n['waktu'] = CarbonImmutable::parse($n['waktu']);
            $n['dibaca'] = $n['dibaca'] || in_array($n['id'], $dibaca, true);
            $semua[] = $n;
        }

        return self::koleksi($semua)->sortByDesc('waktu')->values();
    }

    public static function tambahNotifikasi(string $judul, string $pesan, string $nomor): void
    {
        $id = 100 + count(self::sesi('notifikasi'));

        session()->push(self::SESI.'.notifikasi', [
            'id' => $id, 'judul' => $judul, 'pesan' => $pesan, 'nomor' => $nomor,
            'waktu' => CarbonImmutable::now()->toIso8601String(), 'dibaca' => false,
        ]);
    }

    /**
     * @param  list<int>  $id
     */
    public static function tandaiDibaca(array $id): void
    {
        session()->put(self::SESI.'.dibaca', array_values(array_unique([...self::idDibaca(), ...$id])));
    }

    /**
     * @return list<int>
     */
    private static function idDibaca(): array
    {
        $nilai = session(self::SESI.'.dibaca', []);

        return is_array($nilai) ? array_values(array_map(intval(...), $nilai)) : [];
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
            Peminjaman::query()->where('is_demo', true)->delete();

            foreach ([InventarisSeeder::class, PeminjamanSeeder::class] as $seeder) {
                app($seeder)->setContainer(app())->__invoke();
            }
        });

        session()->forget(self::SESI);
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
     * Baca satu bagian data contoh di sesi sebagai daftar baris.
     *
     * @return array<array-key, array<string, mixed>>
     */
    private static function sesi(string $bagian): array
    {
        $nilai = session(self::SESI.'.'.$bagian, []);

        return is_array($nilai) ? array_filter($nilai, is_array(...)) : [];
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
