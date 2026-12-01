<?php

namespace Database\Seeders;

use App\Models\JenisInventaris;
use Illuminate\Database\Seeder;

/**
 * Empat kategori inventaris sesuai SKPL 1.2.
 */
class JenisInventarisSeeder extends Seeder
{
    /**
     * @var array<string, string>
     */
    public const JENIS = [
        'Kendaraan Dinas' => 'KD',
        'Peralatan Kantor' => 'PO',
        'Perangkat Elektronik' => 'EL',
        'Pendukung Kegiatan' => 'PK',
    ];

    public function run(): void
    {
        foreach (self::JENIS as $nama => $prefiks) {
            JenisInventaris::updateOrCreate(['nama' => $nama], ['prefiks_kode' => $prefiks]);
        }
    }
}
