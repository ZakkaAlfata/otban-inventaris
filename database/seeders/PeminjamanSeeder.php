<?php

namespace Database\Seeders;

use App\Enums\KondisiInventaris;
use App\Enums\StatusPeminjaman;
use App\Models\Inventaris;
use App\Models\Peminjaman;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Peminjaman contoh, dibuat relatif terhadap hari ini agar semua status dapat dicoba.
 * Memerlukan PenggunaSeeder dan InventarisSeeder.
 */
class PeminjamanSeeder extends Seeder
{
    private const PEMUTUS = 'siti@otban3.go.id';

    private const PETUGAS = 'rudi@otban3.go.id';

    public function run(): void
    {
        $pengguna = User::query()->get()->keyBy('email');

        foreach ($this->data() as $baris) {
            $pemohon = $pengguna[$baris['pemohon']];
            $status = $baris['status'];

            // Fixture demo hanya boleh mengacu pada inventaris yang memang ditandai demo.
            $inventaris = Inventaris::query()
                ->whereKey($baris['inventaris_id'])
                ->where('is_demo', true)
                ->first();

            if ($inventaris === null) {
                continue;
            }

            // Jangan menambahkan peminjaman demo ke inventaris yang sedang dipakai transaksi operasional.
            if (Peminjaman::query()
                ->where('inventaris_id', $inventaris->id)
                ->where('is_demo', false)
                ->exists()) {
                continue;
            }

            $peminjaman = Peminjaman::query()->firstOrNew(['nomor' => $baris['nomor']]);

            // Jangan menimpa nomor pengajuan operasional yang bukan fixture demo.
            if ($peminjaman->exists && ! $peminjaman->is_demo) {
                continue;
            }

            $peminjaman->fill([
                'pemohon_id' => $pemohon->id,
                'unit_kerja_id' => $pemohon->unit_kerja_id,
                'inventaris_id' => $baris['inventaris_id'],
                'jumlah' => $baris['jumlah'],
                'mulai' => $baris['mulai'],
                'selesai' => $baris['selesai'],
                'kegiatan' => $baris['kegiatan'],
                'keperluan' => $baris['keperluan'],
                'status' => $status,
                'diajukan_pada' => $baris['diajukan'],
                'alasan' => $baris['alasan'] ?? null,
                'diputus_oleh_id' => isset($baris['keputusan']) ? $pengguna[self::PEMUTUS]->id : null,
                'keputusan_pada' => $baris['keputusan'] ?? null,
                'diserahkan_pada' => $baris['diserahkan'] ?? null,
                'jumlah_diserahkan' => $baris['jumlah_diserahkan'] ?? null,
                'kondisi_serah' => isset($baris['diserahkan']) ? KondisiInventaris::Baik : null,
                'kelengkapan_serah' => isset($baris['diserahkan']) ? 'Lengkap' : null,
                'petugas_serah_id' => isset($baris['diserahkan']) ? $pengguna[self::PETUGAS]->id : null,
                'dikembalikan_pada' => $baris['dikembalikan'] ?? null,
                'jumlah_kembali' => $baris['jumlah_kembali'] ?? null,
                'kondisi_kembali' => isset($baris['dikembalikan']) ? KondisiInventaris::Baik : null,
                'kelengkapan_kembali' => isset($baris['dikembalikan']) ? 'Lengkap' : null,
                'petugas_kembali_id' => isset($baris['dikembalikan']) ? $pengguna[self::PETUGAS]->id : null,
                'waktu_dicatat' => $baris['dikembalikan'] ?? null,
                'terlambat_menit' => $baris['terlambat_menit'] ?? null,
                'dibatalkan_oleh' => $baris['dibatalkan_oleh'] ?? null,
                'dibatalkan_pada' => $baris['dibatalkan_pada'] ?? null,
            ]);
            $peminjaman->forceFill(['is_demo' => true])->save();

            $peminjaman->riwayatStatus()->delete();
            $this->catatRiwayat($peminjaman, $baris, $pengguna[self::PEMUTUS]->id, $pengguna[self::PETUGAS]->id);
        }
    }

    /**
     * Susun ulang jejak status dari waktu-waktu yang tercatat.
     *
     * @param  array<string, mixed>  $baris
     */
    private function catatRiwayat(Peminjaman $p, array $baris, int $pemutusId, int $petugasId): void
    {
        $akhir = $p->status;
        $langkah = [[StatusPeminjaman::Menunggu, $p->pemohon_id, $p->diajukan_pada]];

        if ($p->keputusan_pada) {
            $langkah[] = [$akhir === StatusPeminjaman::Ditolak ? StatusPeminjaman::Ditolak : StatusPeminjaman::Disetujui, $pemutusId, $p->keputusan_pada];
        }

        if ($p->diserahkan_pada) {
            $langkah[] = [StatusPeminjaman::SedangDipinjam, $petugasId, $p->diserahkan_pada];
        }

        if ($akhir === StatusPeminjaman::Terlambat || $p->terlambat_menit) {
            $langkah[] = [StatusPeminjaman::Terlambat, null, $p->selesai];
        }

        if ($p->dikembalikan_pada) {
            $langkah[] = [StatusPeminjaman::Selesai, $petugasId, $p->dikembalikan_pada];
        }

        if ($p->dibatalkan_pada) {
            $langkah[] = [StatusPeminjaman::Dibatalkan, $petugasId, $p->dibatalkan_pada];
        }

        foreach ($langkah as [$status, $olehId, $pada]) {
            $p->riwayatStatus()->make(['status' => $status, 'oleh_id' => $olehId])
                ->forceFill(['created_at' => $pada, 'updated_at' => $pada])
                ->save();
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function data(): array
    {
        $hari = CarbonImmutable::today();
        $saya = 'test@example.com';

        return [
            ['nomor' => 'PGJ-2026-0005', 'pemohon' => $saya, 'inventaris_id' => 6, 'jumlah' => 1, 'mulai' => $hari->subDays(14)->setTime(8, 0), 'selesai' => $hari->subDays(14)->setTime(12, 0), 'kegiatan' => 'Sosialisasi Keselamatan', 'keperluan' => 'Pengeras suara acara', 'status' => StatusPeminjaman::Dibatalkan, 'diajukan' => $hari->subDays(17)->setTime(9, 0), 'keputusan' => $hari->subDays(16)->setTime(10, 0), 'alasan' => 'Dibatalkan Pengelola Inventaris: speaker kanan rusak saat diperiksa sebelum penyerahan.', 'dibatalkan_oleh' => 'Pengelola Inventaris', 'dibatalkan_pada' => $hari->subDays(14)->setTime(7, 30)],
            ['nomor' => 'PGJ-2026-0006', 'pemohon' => 'budi@otban3.go.id', 'inventaris_id' => 5, 'jumlah' => 1, 'mulai' => $hari->subDays(10)->setTime(9, 0), 'selesai' => $hari->subDays(10)->setTime(15, 0), 'kegiatan' => 'Dokumentasi Latihan PKP-PK', 'keperluan' => 'Dokumentasi', 'status' => StatusPeminjaman::Selesai, 'diajukan' => $hari->subDays(12)->setTime(9, 0), 'keputusan' => $hari->subDays(12)->setTime(11, 0), 'diserahkan' => $hari->subDays(10)->setTime(8, 50), 'dikembalikan' => $hari->subDays(9)->setTime(8, 30), 'jumlah_diserahkan' => 1, 'jumlah_kembali' => 1, 'terlambat_menit' => 1050],
            ['nomor' => 'PGJ-2026-0008', 'pemohon' => $saya, 'inventaris_id' => 4, 'jumlah' => 1, 'mulai' => $hari->subDays(7)->setTime(13, 0), 'selesai' => $hari->subDays(7)->setTime(15, 0), 'kegiatan' => 'Pelatihan Internal', 'keperluan' => 'Materi pelatihan', 'status' => StatusPeminjaman::Selesai, 'diajukan' => $hari->subDays(9)->setTime(14, 0), 'keputusan' => $hari->subDays(9)->setTime(15, 30), 'diserahkan' => $hari->subDays(7)->setTime(12, 50), 'dikembalikan' => $hari->subDays(7)->setTime(14, 55), 'jumlah_diserahkan' => 1, 'jumlah_kembali' => 1],
            ['nomor' => 'PGJ-2026-0009', 'pemohon' => 'siti@otban3.go.id', 'inventaris_id' => 8, 'jumlah' => 4, 'mulai' => $hari->subDays(5)->setTime(8, 0), 'selesai' => $hari->subDays(5)->setTime(12, 0), 'kegiatan' => 'Rapat Bagian', 'keperluan' => 'Perlengkapan rapat', 'status' => StatusPeminjaman::Selesai, 'diajukan' => $hari->subDays(8)->setTime(9, 0), 'keputusan' => $hari->subDays(8)->setTime(10, 0), 'diserahkan' => $hari->subDays(5)->setTime(7, 50), 'dikembalikan' => $hari->subDays(5)->setTime(12, 10), 'jumlah_diserahkan' => 4, 'jumlah_kembali' => 4],
            ['nomor' => 'PGJ-2026-0010', 'pemohon' => $saya, 'inventaris_id' => 5, 'jumlah' => 1, 'mulai' => $hari->subDays(3)->setTime(9, 0), 'selesai' => $hari->subDays(3)->setTime(11, 0), 'kegiatan' => 'Dokumentasi Sosialisasi', 'keperluan' => 'Dokumentasi kegiatan internal', 'status' => StatusPeminjaman::Ditolak, 'diajukan' => $hari->subDays(5)->setTime(8, 12), 'keputusan' => $hari->subDays(5)->setTime(10, 3), 'alasan' => 'Jadwal bentrok dengan peminjaman Bidang Pelayanan dan Pengoperasian Bandar Udara pada jam yang sama. Slot tersedia pukul 13.00–15.00.'],
            ['nomor' => 'PGJ-2026-0011', 'pemohon' => 'siti@otban3.go.id', 'inventaris_id' => 4, 'jumlah' => 2, 'mulai' => $hari->subDay()->setTime(8, 0), 'selesai' => $hari->subDay()->setTime(16, 0), 'kegiatan' => 'Audit Dokumen', 'keperluan' => 'Pengolahan data audit', 'status' => StatusPeminjaman::Terlambat, 'diajukan' => $hari->subDays(4)->setTime(9, 0), 'keputusan' => $hari->subDays(4)->setTime(10, 0), 'diserahkan' => $hari->subDay()->setTime(7, 55), 'jumlah_diserahkan' => 2],
            ['nomor' => 'PGJ-2026-0012', 'pemohon' => $saya, 'inventaris_id' => 3, 'jumlah' => 1, 'mulai' => $hari->setTime(9, 0), 'selesai' => $hari->setTime(11, 0), 'kegiatan' => 'Presentasi Evaluasi', 'keperluan' => 'Presentasi evaluasi triwulan', 'status' => StatusPeminjaman::SedangDipinjam, 'diajukan' => $hari->subDays(3)->setTime(9, 5), 'keputusan' => $hari->subDays(3)->setTime(11, 0), 'diserahkan' => $hari->setTime(8, 55), 'jumlah_diserahkan' => 1],
            ['nomor' => 'PGJ-2026-0013', 'pemohon' => 'andi@otban3.go.id', 'inventaris_id' => 1, 'jumlah' => 1, 'mulai' => $hari->setTime(8, 0), 'selesai' => $hari->setTime(15, 0), 'kegiatan' => 'Inspeksi Bandara', 'keperluan' => 'Kunjungan lapangan', 'status' => StatusPeminjaman::SedangDipinjam, 'diajukan' => $hari->subDays(2)->setTime(9, 0), 'keputusan' => $hari->subDays(2)->setTime(11, 0), 'diserahkan' => $hari->setTime(7, 50), 'jumlah_diserahkan' => 1],
            ['nomor' => 'PGJ-2026-0014', 'pemohon' => $saya, 'inventaris_id' => 2, 'jumlah' => 1, 'mulai' => $hari->addDay()->setTime(8, 0), 'selesai' => $hari->addDay()->setTime(15, 0), 'kegiatan' => 'Inspeksi Bandar Udara', 'keperluan' => 'Transportasi tim inspeksi', 'status' => StatusPeminjaman::Disetujui, 'diajukan' => $hari->subDays(2)->setTime(8, 12), 'keputusan' => $hari->subDays(2)->setTime(13, 40)],
            ['nomor' => 'PGJ-2026-0015', 'pemohon' => $saya, 'inventaris_id' => 4, 'jumlah' => 2, 'mulai' => $hari->addDays(2)->setTime(9, 0), 'selesai' => $hari->addDays(2)->setTime(12, 0), 'kegiatan' => 'Rapat Koordinasi Bulanan', 'keperluan' => 'Presentasi laporan kegiatan bagian', 'status' => StatusPeminjaman::Menunggu, 'diajukan' => $hari->subDay()->setTime(10, 24)],
            ['nomor' => 'PGJ-2026-0016', 'pemohon' => 'budi@otban3.go.id', 'inventaris_id' => 4, 'jumlah' => 2, 'mulai' => $hari->addDays(2)->setTime(8, 0), 'selesai' => $hari->addDays(2)->setTime(12, 0), 'kegiatan' => 'Pelatihan Keamanan', 'keperluan' => 'Materi pelatihan', 'status' => StatusPeminjaman::Disetujui, 'diajukan' => $hari->subDay()->setTime(9, 0), 'keputusan' => $hari->subDay()->setTime(10, 0)],
            ['nomor' => 'PGJ-2026-0017', 'pemohon' => 'budi@otban3.go.id', 'inventaris_id' => 5, 'jumlah' => 1, 'mulai' => $hari->addDays(3)->setTime(13, 0), 'selesai' => $hari->addDays(3)->setTime(16, 0), 'kegiatan' => 'Dokumentasi Kegiatan', 'keperluan' => 'Dokumentasi', 'status' => StatusPeminjaman::Disetujui, 'diajukan' => $hari->subDay()->setTime(11, 0), 'keputusan' => $hari->subDay()->setTime(13, 0)],
            ['nomor' => 'PGJ-2026-0018', 'pemohon' => 'rudi@otban3.go.id', 'inventaris_id' => 8, 'jumlah' => 6, 'mulai' => $hari->addDay()->setTime(7, 0), 'selesai' => $hari->addDay()->setTime(17, 0), 'kegiatan' => 'Rapat Kerja', 'keperluan' => 'Perlengkapan rapat', 'status' => StatusPeminjaman::Disetujui, 'diajukan' => $hari->subDays(2)->setTime(15, 0), 'keputusan' => $hari->subDay()->setTime(9, 0)],
            ['nomor' => 'PGJ-2026-0019', 'pemohon' => 'andi@otban3.go.id', 'inventaris_id' => 2, 'jumlah' => 1, 'mulai' => $hari->addDays(4)->setTime(8, 0), 'selesai' => $hari->addDays(5)->setTime(17, 0), 'kegiatan' => 'Pengawasan Bandara Wilayah', 'keperluan' => 'Perjalanan dinas dua hari', 'status' => StatusPeminjaman::Disetujui, 'diajukan' => $hari->subDay()->setTime(8, 30), 'keputusan' => $hari->setTime(8, 40)],
            ['nomor' => 'PGJ-2026-0021', 'pemohon' => 'siti@otban3.go.id', 'inventaris_id' => 1, 'jumlah' => 1, 'mulai' => $hari->setTime(13, 0), 'selesai' => $hari->setTime(17, 0), 'kegiatan' => 'Rapat di Kantor Dinas Perhubungan', 'keperluan' => 'Perjalanan dinas dalam kota', 'status' => StatusPeminjaman::Menunggu, 'diajukan' => $hari->subDay()->setTime(16, 5)],
            ['nomor' => 'PGJ-2026-0022', 'pemohon' => 'rudi@otban3.go.id', 'inventaris_id' => 3, 'jumlah' => 2, 'mulai' => $hari->addDays(2)->setTime(13, 0), 'selesai' => $hari->addDays(2)->setTime(15, 0), 'kegiatan' => 'Sosialisasi Kepegawaian', 'keperluan' => 'Presentasi dua ruang', 'status' => StatusPeminjaman::Menunggu, 'diajukan' => $hari->subDay()->setTime(14, 30)],
            ['nomor' => 'PGJ-2026-0023', 'pemohon' => 'andi@otban3.go.id', 'inventaris_id' => 4, 'jumlah' => 1, 'mulai' => $hari->addDays(2)->setTime(9, 0), 'selesai' => $hari->addDays(2)->setTime(12, 0), 'kegiatan' => 'Penyusunan Laporan Pengawasan', 'keperluan' => 'Pengolahan data lapangan', 'status' => StatusPeminjaman::Menunggu, 'diajukan' => $hari->setTime(8, 10)],
        ];
    }
}
