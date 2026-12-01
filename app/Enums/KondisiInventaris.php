<?php

namespace App\Enums;

/**
 * Kondisi fisik inventaris (SKPL Tabel 4.15 & 4.12).
 */
enum KondisiInventaris: string
{
    case Baik = 'baik';
    case RusakRingan = 'rusak_ringan';
    case RusakBerat = 'rusak_berat';
    case Hilang = 'hilang';

    public function label(): string
    {
        return match ($this) {
            self::Baik => 'Baik',
            self::RusakRingan => 'Rusak Ringan',
            self::RusakBerat => 'Rusak Berat',
            self::Hilang => 'Hilang',
        };
    }

    public static function dariLabel(string $label): self
    {
        foreach (self::cases() as $kondisi) {
            if ($kondisi->label() === $label) {
                return $kondisi;
            }
        }

        throw new \ValueError("Kondisi inventaris tidak dikenal: {$label}");
    }
}
