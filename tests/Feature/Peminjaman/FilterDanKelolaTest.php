<?php

use App\Enums\Peran;
use App\Enums\StatusInventaris;
use App\Models\Inventaris;
use App\Models\User;
use App\Support\DemoData;
use App\Support\Laporan;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

/*
 * Filter jam pada daftar inventaris, filter jenis inventaris pada laporan (SKPL kebutuhan 2 & aturan bisnis 11),
 * dan pencatatan sebagian unit tidak layak pada Kelola Inventaris.
 */

test('daftar inventaris dapat difilter berdasarkan jam penggunaan', function () {
    $hari = CarbonImmutable::today();
    // Sebelum jadwal kembali proyektor contoh (09.00–11.00), agar belum dianggap lewat jadwal.
    $this->travelTo($hari->setTime(8, 0));
    $this->actingAs(pegawaiContoh());

    $halaman = Livewire::test('pages::inventaris.index')
        ->set('tanggal', $hari->format('Y-m-d'))
        ->set('jamMulai', '09:30')
        ->set('jamSelesai', '10:30')
        ->call('terapkan')
        ->assertHasNoErrors();

    expect($halaman->instance()->daftar->firstWhere('id', 3)['tersedia'])->toBe(2);

    $halaman->set('jamMulai', '13:00')->set('jamSelesai', '14:00')->call('terapkan');

    expect($halaman->instance()->daftar->firstWhere('id', 3)['tersedia'])->toBe(3);

    $halaman->set('jamMulai', '10:00')->set('jamSelesai', '09:00')->call('terapkan')
        ->assertHasErrors(['jamSelesai']);
});

test('laporan dapat difilter berdasarkan jenis inventaris', function () {
    $mulai = CarbonImmutable::today()->subDays(60);
    $selesai = CarbonImmutable::today()->addDays(60);
    $this->actingAs(User::where('email', 'rudi@otban3.go.id')->firstOrFail());

    $kendaraan = DemoData::peminjaman()->where('jenis', 'Kendaraan Dinas')
        ->filter(fn (array $p): bool => $p['mulai']->between($mulai, $selesai->endOfDay()));

    $daftar = Laporan::buat('daftar', $mulai, $selesai, '', 'Kendaraan Dinas');
    $tersedia = Laporan::buat('tersedia', $mulai, $selesai, '', 'Kendaraan Dinas');

    expect($kendaraan)->not->toBeEmpty()
        ->and(array_column($daftar['baris'], 1))->toEqualCanonicalizing($kendaraan->pluck('nomor')->all())
        ->and(array_column($tersedia['baris'], 3))->each->toBe('Kendaraan Dinas')
        ->and($daftar['periode'])->toContain('Kendaraan Dinas');

    $this->get(route('laporan.unduh', ['format' => 'excel', 'kategori' => 'Kendaraan Dinas']))->assertOk();
});

test('pengelola mencatat sebagian unit tidak layak tanpa memblokir unit lainnya', function () {
    $this->actingAs(User::factory()->peran(Peran::Pengelola)->create());
    $laptop = Inventaris::factory()->create(['jumlah_total' => 5]);

    Livewire::test('pages::inventaris.kelola')
        ->call('ubah', $laptop->id)
        ->set('kondisi', 'rusak_ringan')
        ->set('tidakLayak', 9)
        ->call('simpan')
        ->assertHasErrors(['tidakLayak'])
        ->set('tidakLayak', 1)
        ->call('simpan')
        ->assertHasNoErrors();

    expect($laptop->fresh())
        ->jumlah_tidak_layak->toBe(1)
        ->status->toBe(StatusInventaris::Perbaikan)
        ->jumlahLayak()->toBe(4);

    // Mengubah data lain tidak membuat seluruh unit ikut tidak layak.
    Livewire::test('pages::inventaris.kelola')
        ->call('ubah', $laptop->id)
        ->set('lokasi', 'Ruang Rapat')
        ->call('simpan')
        ->assertHasNoErrors();

    expect($laptop->fresh())->jumlah_tidak_layak->toBe(1)->lokasi->toBe('Ruang Rapat');

    // Perbaikan selesai: kondisi Baik + Tersedia memulihkan semua unit.
    Livewire::test('pages::inventaris.kelola')
        ->call('ubah', $laptop->id)
        ->set('kondisi', 'baik')
        ->set('status', 'tersedia')
        ->call('simpan')
        ->assertHasNoErrors();

    expect($laptop->fresh())->jumlah_tidak_layak->toBe(0)->status->toBe(StatusInventaris::Tersedia);
});
