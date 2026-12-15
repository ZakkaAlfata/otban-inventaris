<?php

use App\Support\DemoData;
use Carbon\CarbonImmutable;

/*
 * Aturan ketersediaan SKPL 3.4.1 poin 3 & 4, diuji pada data contoh.
 */

test('inventaris yang sedang perbaikan tidak tersedia', function () {
    $besok = CarbonImmutable::today()->addDay();

    expect(DemoData::tersedia(6, $besok->setTime(8, 0), $besok->setTime(10, 0)))->toBe(0);
});

test('peminjaman beririsan mengurangi stok', function () {
    $hari = CarbonImmutable::today();
    // Sebelum jadwal kembali, agar peminjaman proyektor belum dianggap lewat jadwal.
    $this->travelTo($hari->setTime(8, 0));

    // Proyektor (3 unit) dipakai 1 unit pukul 09.00–11.00.
    expect(DemoData::tersedia(3, $hari->setTime(10, 0), $hari->setTime(12, 0)))->toBe(2)
        // Bersentuhan di batas waktu tidak dianggap beririsan.
        ->and(DemoData::tersedia(3, $hari->setTime(11, 0), $hari->setTime(12, 0)))->toBe(3);
});

test('peminjaman terlambat tetap memakai stok sampai dikembalikan', function () {
    // Laptop (5 unit): 2 unit terlambat — seharusnya kembali kemarin, tetapi belum kembali.
    $mingguDepan = CarbonImmutable::today()->addWeek();

    expect(DemoData::tersedia(4, CarbonImmutable::now(), CarbonImmutable::now()->addHour()))->toBe(3)
        ->and(DemoData::tersedia(4, $mingguDepan->setTime(9, 0), $mingguDepan->setTime(10, 0)))->toBe(3);
});

test('pengajuan menunggu persetujuan tidak mengunci jadwal', function () {
    $lusa = CarbonImmutable::today()->addDays(2);

    // Pada lusa: 2 terlambat + 2 disetujui mengunci; 2 unit milik pengguna masih menunggu → tidak dihitung.
    expect(DemoData::tersedia(4, $lusa->setTime(9, 0), $lusa->setTime(11, 0)))->toBe(1);
});

test('peminjaman yang lewat jadwal tetap memakai stok sebelum ditandai terlambat', function () {
    $hari = CarbonImmutable::today();
    $this->travelTo($hari->setTime(12, 0));

    // Proyektor dijadwalkan kembali pukul 11.00 tetapi masih Sedang Dipinjam.
    expect(DemoData::tersedia(3, $hari->setTime(13, 0), $hari->setTime(14, 0)))->toBe(2);
});

test('pengajuan sendiri dikecualikan saat ajukan ulang', function () {
    $besok = CarbonImmutable::today()->addDay();

    expect(DemoData::tersedia(2, $besok->setTime(9, 0), $besok->setTime(10, 0)))->toBe(0)
        ->and(DemoData::tersedia(2, $besok->setTime(9, 0), $besok->setTime(10, 0), 'PGJ-2026-0014'))->toBe(1);
});
