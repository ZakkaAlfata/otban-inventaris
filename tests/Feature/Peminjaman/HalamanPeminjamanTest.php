<?php

use App\Enums\StatusPeminjaman;
use App\Models\Inventaris;
use App\Models\Peminjaman;
use App\Support\DemoData;
use Livewire\Livewire;

dataset('halaman', [
    'dashboard' => ['/dashboard', 'Dashboard Pegawai'],
    'inventaris' => ['/inventaris', 'Daftar Inventaris'],
    'jadwal' => ['/jadwal', 'Jadwal Peminjaman Mingguan'],
    'pengajuan' => ['/peminjaman/ajukan', 'Pengajuan Peminjaman'],
    'riwayat' => ['/peminjaman', 'Riwayat Peminjaman'],
    'detail' => ['/peminjaman/PGJ-2026-0010', 'Detail Pengajuan'],
    'notifikasi' => ['/notifikasi', 'Notifikasi'],
    'profil' => ['/profil', 'Profil Pengguna'],
]);

test('tamu diarahkan ke halaman login', function (string $url) {
    $this->get($url)->assertRedirect(route('login'));
})->with('halaman');

test('pegawai dapat membuka halaman', function (string $url, string $judul) {
    $this->actingAs(pegawaiContoh())
        ->get($url)
        ->assertOk()
        ->assertSee($judul);
})->with('halaman');

test('detail pengajuan milik pegawai lain tidak dapat dibuka', function () {
    $this->actingAs(pegawaiContoh())
        ->get('/peminjaman/PGJ-2026-0013')
        ->assertNotFound();
});

test('ajukan ulang hanya untuk pengajuan berstatus ditolak', function () {
    $this->actingAs(pegawaiContoh());

    $this->get('/peminjaman/ajukan?ulang=PGJ-2026-0010')->assertOk()->assertSee('Kirim Ulang');
    $this->get('/peminjaman/ajukan?ulang=PGJ-2026-0015')->assertNotFound();
});

test('pengajuan ditolak bila jumlah melebihi stok tersedia', function () {
    $this->actingAs(pegawaiContoh());
    $hari = today()->addDays(2);

    // Laptop (5 unit): 2 unit terlambat belum kembali + 2 unit disetujui 08.00–12.00 → sisa 1 unit.
    Livewire::test('pages::peminjaman.create')
        ->set('jenis', 'Perangkat Elektronik')
        ->set('inventarisId', 4)
        ->set('mulai', $hari->setTime(9, 0)->format('Y-m-d\TH:i'))
        ->set('selesai', $hari->setTime(11, 0)->format('Y-m-d\TH:i'))
        ->set('jumlah', 2)
        ->set('kegiatan', 'Rapat')
        ->set('keperluan', 'Presentasi')
        ->assertSee('Maksimal yang dapat dipinjam pada periode ini: 1 unit')
        ->call('kirim')
        ->assertHasErrors(['jumlah'])
        ->assertSet('terkirim', null);
});

test('pengajuan valid menampilkan pesan berhasil', function () {
    $this->actingAs(pegawaiContoh());
    $hari = today()->addDays(10);

    Livewire::test('pages::peminjaman.create')
        ->set('jenis', 'Perangkat Elektronik')
        ->set('inventarisId', 3)
        ->set('mulai', $hari->setTime(9, 0)->format('Y-m-d\TH:i'))
        ->set('selesai', $hari->addDay()->setTime(16, 0)->format('Y-m-d\TH:i'))
        ->set('jumlah', 2)
        ->set('kegiatan', 'Sosialisasi')
        ->set('keperluan', 'Presentasi materi')
        ->assertSet('durasi', '1 hari 7 jam')
        ->call('kirim')
        ->assertHasNoErrors()
        ->assertSet('terkirim', 'PGJ-2026-0024')
        ->assertSee('Pengajuan Berhasil');

    // Tersimpan di sesi dan muncul di Status & Riwayat.
    expect(DemoData::peminjamanByNomor('PGJ-2026-0024'))
        ->status->toBe(StatusPeminjaman::Menunggu)
        ->jumlah->toBe(2);
    $this->get('/peminjaman')->assertSee('PGJ-2026-0024');
});

test('waktu selesai harus setelah waktu mulai', function () {
    $this->actingAs(pegawaiContoh());
    $hari = today()->addDays(10);

    Livewire::test('pages::peminjaman.create')
        ->set('jenis', 'Perangkat Elektronik')
        ->set('inventarisId', 3)
        ->set('mulai', $hari->setTime(11, 0)->format('Y-m-d\TH:i'))
        ->set('selesai', $hari->setTime(9, 0)->format('Y-m-d\TH:i'))
        ->set('kegiatan', 'Rapat')
        ->set('keperluan', 'Presentasi')
        ->call('kirim')
        ->assertHasErrors(['selesai']);
});

test('pemohon dapat membatalkan pengajuan yang menunggu persetujuan', function () {
    $this->actingAs(pegawaiContoh());

    Livewire::test('pages::peminjaman.show', ['nomor' => 'PGJ-2026-0015'])
        ->call('batalkan')
        ->assertSee('Dibatalkan oleh pemohon.');

    expect(DemoData::peminjamanByNomor('PGJ-2026-0015')['status'])->toBe(StatusPeminjaman::Dibatalkan);
});

test('pengajuan yang sudah disetujui tidak dapat dibatalkan pemohon', function () {
    $pemohon = pegawaiContoh();
    $disetujui = Peminjaman::factory()->status(StatusPeminjaman::Disetujui)->create([
        'pemohon_id' => $pemohon->id,
        'unit_kerja_id' => $pemohon->unit_kerja_id,
        'inventaris_id' => Inventaris::factory()->create()->id,
    ]);
    $this->actingAs($pemohon);

    Livewire::test('pages::peminjaman.show', ['nomor' => $disetujui->nomor])
        ->assertDontSee('Ya, Batalkan')
        ->call('batalkan');

    expect($disetujui->fresh()->status)->toBe(StatusPeminjaman::Disetujui);
});

test('pengajuan yang sedang dipinjam tidak dapat dibatalkan', function () {
    $this->actingAs(pegawaiContoh());

    Livewire::test('pages::peminjaman.show', ['nomor' => 'PGJ-2026-0012'])
        ->assertDontSee('Ya, Batalkan')
        ->call('batalkan');

    expect(DemoData::peminjamanByNomor('PGJ-2026-0012')['status'])->toBe(StatusPeminjaman::SedangDipinjam);
});

test('ajukan ulang memakai nomor yang sama dan kembali menunggu persetujuan', function () {
    $this->actingAs(pegawaiContoh());
    $hari = today()->addDays(10);

    Livewire::test('pages::peminjaman.create', ['ulang' => 'PGJ-2026-0010'])
        ->set('mulai', $hari->setTime(13, 0)->format('Y-m-d\TH:i'))
        ->set('selesai', $hari->setTime(15, 0)->format('Y-m-d\TH:i'))
        ->call('kirim')
        ->assertHasNoErrors()
        ->assertSet('terkirim', 'PGJ-2026-0010');

    expect(DemoData::peminjamanByNomor('PGJ-2026-0010'))
        ->status->toBe(StatusPeminjaman::Menunggu)
        ->alasan->toBeNull();
});
