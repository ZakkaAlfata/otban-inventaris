<?php

namespace App\Support;

use App\Enums\StatusPeminjaman;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Penyusun laporan peminjaman (SKPL 3.1 poin l, aturan bisnis 11).
 * Dipakai bersama oleh halaman Laporan dan unduhan PDF/Excel agar isinya selalu sama.
 */
final class Laporan
{
    /**
     * Delapan jenis laporan sesuai SKPL.
     *
     * @return array<string, string>
     */
    public static function jenis(): array
    {
        return [
            'daftar' => 'Daftar Peminjaman',
            'riwayat_pegawai' => 'Riwayat Peminjaman per Pegawai',
            'sedang_dipinjam' => 'Inventaris Sedang Dipinjam',
            'tersedia' => 'Inventaris Tersedia',
            'terlambat' => 'Inventaris Terlambat Dikembalikan',
            'rekap_periode' => 'Rekap per Periode',
            'rekap_jenis' => 'Rekap per Jenis Inventaris',
            'rekap_unit' => 'Rekap per Bidang/Bagian',
        ];
    }

    /**
     * @return array{grafik: list<array{label: string, nilai: int}>, judul: string, periode: string, ringkasan: array<string, int>, kolom: list<string>, baris: list<list<mixed>>}
     */
    public static function buat(string $jenis, CarbonImmutable $mulai, CarbonImmutable $selesai, string $unit = '', string $kategori = ''): array
    {
        $jenis = array_key_exists($jenis, self::jenis()) ? $jenis : 'daftar';
        $akhir = $selesai->endOfDay();
        $daftarKategori = $kategori !== '' ? [$kategori] : DemoData::jenis();

        $semua = DemoData::peminjaman()
            ->when($unit !== '', fn (Collection $c) => $c->where('unit', $unit))
            ->when($kategori !== '', fn (Collection $c) => $c->where('jenis', $kategori));
        $dalamPeriode = $semua->filter(fn (array $p) => $p['mulai']->between($mulai->startOfDay(), $akhir))->values();

        $ringkasan = [
            'Total Peminjaman' => $dalamPeriode->count(),
            'Sedang Dipinjam' => $semua->where('status', StatusPeminjaman::SedangDipinjam)->count(),
            'Terlambat' => $semua->where('status', StatusPeminjaman::Terlambat)->count(),
            'Selesai' => $dalamPeriode->where('status', StatusPeminjaman::Selesai)->count(),
        ];

        $barisPeminjaman = fn (Collection $c) => $c->values()->map(fn (array $p, int $i) => [
            $i + 1, $p['nomor'], $p['pemohon'], $p['inventaris'], $p['mulai']->translatedFormat('d M Y'), $p['status'], $p['unit'],
        ])->all();
        $kolomPeminjaman = ['No.', 'No. Pengajuan', 'Pemohon', 'Inventaris/Fasilitas', 'Tanggal', 'Status', 'Unit Kerja'];

        [$kolom, $baris] = match ($jenis) {
            'riwayat_pegawai' => [$kolomPeminjaman, $barisPeminjaman($dalamPeriode->sortBy([['pemohon', 'asc'], ['mulai', 'asc']]))],
            'sedang_dipinjam' => [$kolomPeminjaman, $barisPeminjaman($semua->whereIn('status', [StatusPeminjaman::SedangDipinjam, StatusPeminjaman::Terlambat])->sortBy('selesai'))],
            'terlambat' => [
                ['No.', 'No. Pengajuan', 'Pemohon', 'Inventaris/Fasilitas', 'Jadwal Kembali', 'Lama Terlambat', 'Unit Kerja'],
                $semua->filter(fn ($p) => $p['status'] === StatusPeminjaman::Terlambat || ($p['terlambat_menit'] && $p['dikembalikan']?->between($mulai->startOfDay(), $akhir)))
                    ->values()
                    ->map(fn ($p, $i) => [
                        $i + 1, $p['nomor'], $p['pemohon'], $p['inventaris'], $p['selesai']->translatedFormat('d M Y, H.i'),
                        self::lama($p['terlambat_menit'] ?? (int) $p['selesai']->diffInMinutes(CarbonImmutable::now())), $p['unit'],
                    ])->all(),
            ],
            'tersedia' => [
                ['No.', 'Kode', 'Nama Inventaris', 'Kategori', 'Lokasi', 'Tersedia / Total', 'Kondisi'],
                DemoData::inventaris()->when($kategori !== '', fn (Collection $c) => $c->where('jenis', $kategori))->values()->map(fn ($i, $n) => [
                    $n + 1, $i['kode'], $i['nama'], $i['jenis'], $i['lokasi'],
                    DemoData::tersedia($i['id'], CarbonImmutable::now(), CarbonImmutable::now()->addMinute()).' / '.$i['jumlah_total'], $i['kondisi'],
                ])->all(),
            ],
            'rekap_periode' => [
                ['Tanggal', 'Jumlah Peminjaman', 'Selesai', 'Ditolak/Dibatalkan'],
                $dalamPeriode->groupBy(fn (array $p): string => $p['mulai']->format('Y-m-d'))->sortKeys()->map(fn ($g, $tgl) => [
                    CarbonImmutable::parse($tgl)->translatedFormat('d M Y'), $g->count(),
                    $g->where('status', StatusPeminjaman::Selesai)->count(),
                    $g->whereIn('status', [StatusPeminjaman::Ditolak, StatusPeminjaman::Dibatalkan])->count(),
                ])->values()->all(),
            ],
            'rekap_jenis' => [
                ['Jenis Inventaris', 'Jumlah Peminjaman', 'Unit Dipinjam', 'Selesai'],
                collect($daftarKategori)->map(fn ($j) => [
                    $j, $dalamPeriode->where('jenis', $j)->count(), $dalamPeriode->where('jenis', $j)->sum('jumlah'),
                    $dalamPeriode->where('jenis', $j)->where('status', StatusPeminjaman::Selesai)->count(),
                ])->all(),
            ],
            'rekap_unit' => [
                ['Bidang/Bagian', ...$daftarKategori, 'Total'],
                $dalamPeriode->groupBy(fn (array $p): string => (string) $p['unit'])->sortKeys()->map(fn ($g, $u) => [
                    $u, ...collect($daftarKategori)->map(fn ($j) => $g->where('jenis', $j)->count())->all(), $g->count(),
                ])->values()->all(),
            ],
            // 'daftar' dan nilai lain (sudah dinormalisasi di atas menjadi 'daftar').
            default => [$kolomPeminjaman, $barisPeminjaman($dalamPeriode->sortBy('mulai'))],
        };

        // Grafik jumlah peminjaman per jenis inventaris pada periode terpilih (Storyboard 5.14).
        $grafik = array_map(fn (string $j): array => [
            'label' => $j,
            'nilai' => $dalamPeriode->where('jenis', $j)->count(),
        ], $daftarKategori);

        return [
            'grafik' => $grafik,
            'judul' => self::jenis()[$jenis],
            'periode' => $mulai->translatedFormat('d M Y').' – '.$selesai->translatedFormat('d M Y')
                .($unit !== '' ? ' · '.$unit : '').($kategori !== '' ? ' · '.$kategori : ''),
            'ringkasan' => $ringkasan,
            'kolom' => $kolom,
            'baris' => array_values(array_map(array_values(...), $baris)),
        ];
    }

    /**
     * Teks sel untuk unduhan (status menjadi label).
     */
    public static function teks(mixed $sel): string
    {
        return $sel instanceof StatusPeminjaman ? $sel->label() : (string) $sel;
    }

    public static function lama(int $menit): string
    {
        $hari = intdiv($menit, 1440);
        $jam = intdiv($menit % 1440, 60);

        return trim(($hari ? "{$hari} hari " : '').($jam ? "{$jam} jam" : ($hari ? '' : ($menit % 60).' menit')));
    }
}
