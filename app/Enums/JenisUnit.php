<?php

namespace App\Enums;

/**
 * Jenis unit kerja dalam struktur organisasi OTBAN III (PM 41 Tahun 2011).
 */
enum JenisUnit: string
{
    case Kantor = 'kantor';
    case Bagian = 'bagian';
    case Bidang = 'bidang';
    case Subbagian = 'subbagian';
    case Seksi = 'seksi';

    public function label(): string
    {
        return match ($this) {
            self::Kantor => 'Kantor',
            self::Bagian => 'Bagian',
            self::Bidang => 'Bidang',
            self::Subbagian => 'Subbagian',
            self::Seksi => 'Seksi',
        };
    }
}
