<?php

namespace App\Enums;

use App\Models\User;

/**
 * Peran pengguna sesuai SKPL 2.3 (Pegawai, Atasan/Kepala Bagian, Pengelola Inventaris).
 */
enum Peran: string
{
    case Pegawai = 'pegawai';
    case Atasan = 'atasan';
    case Pengelola = 'pengelola';

    public function label(): string
    {
        return match ($this) {
            self::Pegawai => 'Pegawai',
            self::Atasan => 'Atasan/Kepala Bagian',
            self::Pengelola => 'Pengelola Inventaris',
        };
    }

    public function labelSingkat(): string
    {
        return match ($this) {
            self::Pegawai => 'Pegawai',
            self::Atasan => 'Atasan/Kabag',
            self::Pengelola => 'Pengelola',
        };
    }

    /**
     * Peran milik pengguna yang sedang login (Pegawai bila belum login).
     */
    public static function aktif(): self
    {
        $pengguna = auth()->user();

        return $pengguna instanceof User ? $pengguna->peran : self::Pegawai;
    }

    /**
     * Hentikan permintaan dengan 403 bila peran aktif tidak termasuk yang diizinkan.
     */
    public static function wajib(self ...$peran): void
    {
        abort_unless(in_array(self::aktif(), $peran, true), 403, 'Halaman ini hanya untuk '.collect($peran)->map->label()->implode(' / ').'.');
    }
}
