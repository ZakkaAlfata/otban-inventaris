<?php

namespace Database\Seeders;

use App\Enums\KondisiInventaris;
use App\Enums\StatusInventaris;
use App\Models\Inventaris;
use App\Models\JenisInventaris;
use App\Models\Peminjaman;
use Illuminate\Database\Seeder;

/**
 * Inventaris contoh OTBAN III.
 *
 * Id ditetapkan agar cocok dengan data peminjaman contoh (App\Support\DemoData) sampai peminjaman
 * dipindahkan ke database pada Tahap 3.
 */
class InventarisSeeder extends Seeder
{
    /**
     * @var list<array{0: int, 1: string, 2: string, 3: string, 4: string, 5: int, 6: int, 7: KondisiInventaris, 8: StatusInventaris}>
     */
    public const INVENTARIS = [
        [1, 'KD-01', 'Kendaraan Dinas L 1234 XX', 'Kendaraan Dinas', 'Pool Kendaraan', 1, 0, KondisiInventaris::Baik, StatusInventaris::Tersedia],
        [2, 'KD-02', 'Kendaraan Dinas L 5678 XX', 'Kendaraan Dinas', 'Pool Kendaraan', 1, 0, KondisiInventaris::Baik, StatusInventaris::Tersedia],
        [3, 'EL-01', 'Proyektor Epson', 'Perangkat Elektronik', 'Gudang Umum', 3, 0, KondisiInventaris::Baik, StatusInventaris::Tersedia],
        [4, 'EL-02', 'Laptop Dinas 14 inci', 'Perangkat Elektronik', 'Ruang TIK', 5, 0, KondisiInventaris::Baik, StatusInventaris::Tersedia],
        [5, 'EL-03', 'Kamera Dokumentasi', 'Perangkat Elektronik', 'Gudang Umum', 2, 0, KondisiInventaris::Baik, StatusInventaris::Tersedia],
        [6, 'PK-01', 'Sound System Portabel', 'Pendukung Kegiatan', 'Gudang Umum', 1, 1, KondisiInventaris::RusakRingan, StatusInventaris::Perbaikan],
        [7, 'PK-02', 'Tenda Kegiatan', 'Pendukung Kegiatan', 'Gudang Umum', 2, 0, KondisiInventaris::Baik, StatusInventaris::Tersedia],
        [8, 'PO-01', 'Meja Lipat', 'Peralatan Kantor', 'Gudang Umum', 10, 0, KondisiInventaris::Baik, StatusInventaris::Tersedia],
        [9, 'PO-02', 'Kursi Lipat', 'Peralatan Kantor', 'Gudang Umum', 50, 0, KondisiInventaris::Baik, StatusInventaris::Tersedia],
    ];

    public function run(): void
    {
        $this->call(JenisInventarisSeeder::class);
        $jenis = JenisInventaris::query()->pluck('id', 'nama');

        foreach (self::INVENTARIS as [$id, $kode, $nama, $namaJenis, $lokasi, $total, $tidakLayak, $kondisi, $status]) {
            $inventaris = Inventaris::query()->find($id);

            // Jangan menimpa inventaris operasional yang kebetulan memakai ID fixture.
            if ($inventaris !== null && $inventaris->is_demo === false) {
                continue;
            }

            // Inventaris demo yang sedang dipakai transaksi nyata tidak di-reset.
            if (Peminjaman::query()->where('inventaris_id', $id)->where('is_demo', false)->exists()) {
                continue;
            }

            $inventaris ??= new Inventaris;

            $inventaris->forceFill([
                'id' => $id,
                'kode' => $kode,
                'nama' => $nama,
                'jenis_inventaris_id' => $jenis[$namaJenis],
                'lokasi' => $lokasi,
                'jumlah_total' => $total,
                'jumlah_tidak_layak' => $tidakLayak,
                'kondisi' => $kondisi,
                'status' => $status,
                'aktif' => true,
                'is_demo' => true,
            ])->save();
        }
    }
}
