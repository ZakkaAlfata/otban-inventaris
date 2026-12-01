<?php

namespace Database\Seeders;

use App\Enums\JenisUnit;
use App\Models\UnitKerja;
use Illuminate\Database\Seeder;

/**
 * Struktur organisasi Kantor Otoritas Bandar Udara Wilayah III.
 */
class UnitKerjaSeeder extends Seeder
{
    /**
     * @var array<string, array{jenis: JenisUnit, bawahan: array<string, JenisUnit>}>
     */
    public const STRUKTUR = [
        'Bagian Tata Usaha' => [
            'jenis' => JenisUnit::Bagian,
            'bawahan' => [
                'Subbagian Perencanaan dan Keuangan' => JenisUnit::Subbagian,
                'Subbagian Umum dan Kepegawaian' => JenisUnit::Subbagian,
            ],
        ],
        'Bidang Pelayanan dan Pengoperasian Bandar Udara' => [
            'jenis' => JenisUnit::Bidang,
            'bawahan' => [
                'Seksi Fasilitas dan Pelayanan Bandar Udara' => JenisUnit::Seksi,
                'Seksi Pengoperasian Bandar Udara' => JenisUnit::Seksi,
            ],
        ],
        'Bidang Keamanan, Angkutan Udara dan Kelaikudaraan' => [
            'jenis' => JenisUnit::Bidang,
            'bawahan' => [
                'Seksi Keamanan Penerbangan dan Pelayanan Darurat' => JenisUnit::Seksi,
                'Seksi Angkutan Udara, Kelaikudaraan dan Pengoperasian Pesawat Udara' => JenisUnit::Seksi,
            ],
        ],
    ];

    public function run(): void
    {
        $kantor = UnitKerja::updateOrCreate(
            ['nama' => 'Kantor Otoritas Bandar Udara Wilayah III'],
            ['jenis' => JenisUnit::Kantor, 'induk_id' => null],
        );

        foreach (self::STRUKTUR as $nama => $unit) {
            $induk = UnitKerja::updateOrCreate(['nama' => $nama], ['jenis' => $unit['jenis'], 'induk_id' => $kantor->id]);

            foreach ($unit['bawahan'] as $namaBawahan => $jenis) {
                UnitKerja::updateOrCreate(['nama' => $namaBawahan], ['jenis' => $jenis, 'induk_id' => $induk->id]);
            }
        }
    }
}
