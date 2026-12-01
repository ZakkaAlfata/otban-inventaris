<?php

namespace App\Enums;

/**
 * Status ketersediaan inventaris yang diatur Pengelola (Figma 12_kelola_inventaris).
 */
enum StatusInventaris: string
{
    case Tersedia = 'tersedia';
    case TidakTersedia = 'tidak_tersedia';
    case Perbaikan = 'perbaikan';

    public function label(): string
    {
        return match ($this) {
            self::Tersedia => 'Tersedia',
            self::TidakTersedia => 'Tidak tersedia',
            self::Perbaikan => 'Perbaikan',
        };
    }

    public static function dariLabel(string $label): self
    {
        foreach (self::cases() as $status) {
            if ($status->label() === $label) {
                return $status;
            }
        }

        throw new \ValueError("Status inventaris tidak dikenal: {$label}");
    }
}
