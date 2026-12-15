<?php

namespace App\Enums;

/**
 * Status pengajuan peminjaman sesuai SKPL Tabel 3.2.
 */
enum StatusPeminjaman: string
{
    case Menunggu = 'menunggu_persetujuan';
    case Disetujui = 'disetujui';
    case Ditolak = 'ditolak';
    case Dibatalkan = 'dibatalkan';
    case SedangDipinjam = 'sedang_dipinjam';
    case Terlambat = 'terlambat';
    case Selesai = 'selesai';

    public function label(): string
    {
        return match ($this) {
            self::Menunggu => 'Menunggu Persetujuan',
            self::Disetujui => 'Disetujui',
            self::Ditolak => 'Ditolak',
            self::Dibatalkan => 'Dibatalkan',
            self::SedangDipinjam => 'Sedang Dipinjam',
            self::Terlambat => 'Terlambat',
            self::Selesai => 'Selesai',
        };
    }

    /**
     * Label ringkas untuk tabel yang sempit (Figma 09, 10, 11, 15).
     */
    public function labelSingkat(): string
    {
        return match ($this) {
            self::Menunggu => 'Menunggu',
            self::SedangDipinjam => 'Dipinjam',
            default => $this->label(),
        };
    }

    /**
     * Warna badge Flux untuk status ini.
     */
    public function color(): string
    {
        return match ($this) {
            self::Menunggu => 'amber',
            self::Disetujui => 'sky',
            self::Ditolak => 'red',
            self::Dibatalkan => 'zinc',
            self::SedangDipinjam => 'indigo',
            self::Terlambat => 'orange',
            self::Selesai => 'green',
        };
    }

    /**
     * Status yang mengunci jadwal inventaris (SKPL aturan bisnis 4).
     */
    public function menguncJadwal(): bool
    {
        return in_array($this, self::pengunciJadwal(), true);
    }

    /**
     * @return list<self>
     */
    public static function pengunciJadwal(): array
    {
        return [self::Disetujui, self::SedangDipinjam, self::Terlambat];
    }

    /**
     * Pemohon hanya boleh membatalkan pengajuan yang masih Menunggu Persetujuan (SKPL use case Batalkan Pengajuan,
     * Tabel 4.6). Pengajuan Disetujui hanya dapat dibatalkan Pengelola Inventaris bila barang rusak sebelum diserahkan.
     */
    public function dapatDibatalkan(): bool
    {
        return $this === self::Menunggu;
    }
}
