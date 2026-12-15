<?php

use App\Enums\StatusPeminjaman;
use App\Models\Inventaris;
use App\Models\Peminjaman;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

/*
 * Fitur yang disesuaikan dengan SKPL: Pemantauan Keterlambatan (Tabel 4.14), pemakaian hari ini di Dashboard (kebutuhan 11),
 * grafik laporan (Storyboard 5.14), filter jenis riwayat (5.6), cari/filter Kelola Inventaris (5.13), dan Daftar Inventaris (5.3).
 */

test('pengelola memantau keterlambatan dan mengirim pengingat manual', function () {
    $pemohon = User::factory()->create();
    $terlambat = Peminjaman::factory()->status(StatusPeminjaman::Terlambat)->create([
        'pemohon_id' => $pemohon->id,
        'mulai' => now()->subHours(4),
        'selesai' => now()->subHours(2),
    ]);

    $this->actingAs(pengelolaContoh());

    $halaman = Livewire::test('pages::keterlambatan.index')
        ->assertSee($terlambat->nomor)
        ->assertSee('2 jam')
        ->call('kirimPengingat', $terlambat->nomor);

    expect($halaman->instance()->terlambat->pluck('nomor'))->toContain($terlambat->nomor)
        ->and($pemohon->notifications()->where('data->nomor', $terlambat->nomor)->sole()->data['judul'])
        ->toBe('Peringatan keterlambatan pengembalian');
});

test('halaman pemantauan keterlambatan hanya untuk pengelola', function () {
    $this->actingAs(pegawaiContoh())->get(route('keterlambatan.index'))->assertForbidden();
    $this->actingAs(pengelolaContoh())->get(route('keterlambatan.index'))->assertOk()->assertSee('Cetak Laporan Keterlambatan');
});

test('dashboard menampilkan pemakaian inventaris hari ini kepada pegawai', function () {
    $this->travelTo(CarbonImmutable::today()->setTime(8, 0));
    $hariIni = Peminjaman::factory()->status(StatusPeminjaman::Disetujui)->create([
        'kegiatan' => 'Rapat koordinasi hari ini',
        'mulai' => now()->addHours(2),
        'selesai' => now()->addHours(3),
    ]);
    Peminjaman::factory()->status(StatusPeminjaman::Disetujui)->create([
        'kegiatan' => 'Rapat lusa',
        'mulai' => now()->addDays(2),
        'selesai' => now()->addDays(2)->addHour(),
    ]);

    $this->actingAs(pegawaiContoh());

    $dashboard = Livewire::test('pages::dashboard')->assertSee('Rapat koordinasi hari ini')->assertDontSee('Rapat lusa');

    expect($dashboard->instance()->pemakaianHariIni->pluck('nomor'))->toContain($hariIni->nomor);
});

test('laporan menampilkan grafik peminjaman per jenis inventaris', function () {
    $this->actingAs(pengelolaContoh());

    Livewire::test('pages::laporan.index')->assertSee('Grafik Jumlah Peminjaman per Jenis Inventaris');
});

test('riwayat dapat difilter berdasarkan jenis inventaris', function () {
    $pegawai = pegawaiContoh();
    $milikPegawai = Peminjaman::query()->with('inventaris.jenis')->where('pemohon_id', $pegawai->id)->get();
    $jenis = $milikPegawai->first()->inventaris->jenis->nama;

    $this->actingAs($pegawai);

    $riwayat = Livewire::test('pages::peminjaman.index')->set('jenis', $jenis)->instance()->riwayat;

    expect($riwayat)->not->toBeEmpty()
        ->and($riwayat->pluck('jenis')->unique()->all())->toBe([$jenis]);
});

test('kelola inventaris dapat dicari dan difilter', function () {
    $barang = Inventaris::factory()->create(['nama' => 'Kamera Dokumentasi Khusus']);

    $this->actingAs(pengelolaContoh());

    $halaman = Livewire::test('pages::inventaris.kelola')->set('cari', 'dokumentasi khusus');

    expect($halaman->instance()->tampil->pluck('id')->all())->toBe([$barang->id]);

    $halaman->call('resetFilter')->set('filterJenis', (string) $barang->jenis_inventaris_id);

    expect($halaman->instance()->tampil->pluck('jenis_inventaris_id')->unique()->all())->toBe([$barang->jenis_inventaris_id]);
});

test('daftar inventaris menampilkan lokasi dan tombol ajukan dengan jadwal terpilih', function () {
    $this->travelTo(CarbonImmutable::today()->setTime(8, 0));
    $besok = CarbonImmutable::tomorrow();
    $barang = Inventaris::factory()->create(['nama' => 'Tenda Lapangan', 'lokasi' => 'Gudang Belakang']);

    $this->actingAs(pegawaiContoh());

    $halaman = Livewire::test('pages::inventaris.index')
        ->set('tanggal', $besok->format('Y-m-d'))
        ->set('jamMulai', '09:00')
        ->set('jamSelesai', '10:00')
        ->call('terapkan')
        ->assertSee('Gudang Belakang');

    expect($halaman->instance()->parameterAjukan($barang->id))->toBe([
        'inventaris' => $barang->id,
        'mulai' => $besok->format('Y-m-d').'T09:00',
        'selesai' => $besok->format('Y-m-d').'T10:00',
    ]);
});
