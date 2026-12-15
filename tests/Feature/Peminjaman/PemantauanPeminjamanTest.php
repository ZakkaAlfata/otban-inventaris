<?php

use App\Enums\StatusPeminjaman;
use App\Models\Inventaris;
use App\Models\Peminjaman;
use App\Models\User;
use App\Support\DemoData;
use Livewire\Livewire;

/*
 * Pemantauan otomatis (SKPL aturan bisnis 8 & 9, kebutuhan 13) dan ubah jadwal/unit oleh Pengelola.
 * Notifikasi diperiksa per nomor pengajuan agar tidak tercampur dengan data contoh.
 */

test('peminjaman yang melewati jadwal kembali otomatis berstatus terlambat dan diperingatkan', function () {
    $pemohon = User::factory()->create();
    $lewat = Peminjaman::factory()->status(StatusPeminjaman::SedangDipinjam)->create([
        'pemohon_id' => $pemohon->id,
        'mulai' => now()->subHours(3),
        'selesai' => now()->subMinute(),
    ]);
    $belumLewat = Peminjaman::factory()->status(StatusPeminjaman::SedangDipinjam)->create([
        'mulai' => now()->subHour(),
        'selesai' => now()->addHours(3),
    ]);

    $this->artisan('peminjaman:pantau')->assertSuccessful();

    $riwayat = $lewat->riwayatStatus()->latest('id')->firstOrFail();

    expect($lewat->fresh()->status)->toBe(StatusPeminjaman::Terlambat)
        ->and($riwayat->oleh_id)->toBeNull()
        ->and($riwayat->catatan)->toContain('otomatis')
        ->and($belumLewat->fresh()->status)->toBe(StatusPeminjaman::SedangDipinjam)
        ->and($pemohon->notifications()->where('data->nomor', $lewat->nomor)->sole()->data['judul'])->toBe('Peminjaman terlambat')
        ->and(pengelolaContoh()->notifications()->where('data->nomor', $lewat->nomor)->count())->toBe(1);

    // Pemantauan berikutnya tidak menandai atau memperingatkan ulang.
    DemoData::pantauPeminjaman();

    expect($pemohon->notifications()->where('data->nomor', $lewat->nomor)->count())->toBe(1)
        ->and($lewat->riwayatStatus()->count())->toBe(1);
});

test('pengajuan disetujui yang kekurangan stok akibat keterlambatan diberi tahu', function () {
    $satuUnit = Inventaris::factory()->create(['jumlah_total' => 1]);
    $tigaUnit = Inventaris::factory()->create(['jumlah_total' => 3]);
    $besok = now()->addDay()->setTime(9, 0);

    foreach ([$satuUnit, $tigaUnit] as $inventaris) {
        Peminjaman::factory()->status(StatusPeminjaman::SedangDipinjam)->create([
            'inventaris_id' => $inventaris->id,
            'mulai' => now()->subHours(3),
            'selesai' => now()->subMinute(),
        ]);
    }

    $pemohonTerdampak = User::factory()->create();
    $terdampak = Peminjaman::factory()->status(StatusPeminjaman::Disetujui)->create([
        'pemohon_id' => $pemohonTerdampak->id,
        'inventaris_id' => $satuUnit->id,
        'mulai' => $besok,
        'selesai' => $besok->copy()->addHours(2),
    ]);
    $pemohonAman = User::factory()->create();
    Peminjaman::factory()->status(StatusPeminjaman::Disetujui)->create([
        'pemohon_id' => $pemohonAman->id,
        'inventaris_id' => $tigaUnit->id,
        'mulai' => $besok,
        'selesai' => $besok->copy()->addHours(2),
    ]);

    expect(DemoData::pantauPeminjaman()['terdampak'])->toBeGreaterThanOrEqual(1)
        ->and($pemohonTerdampak->notifications()->sole()->data['judul'])->toBe('Jadwal peminjaman terdampak keterlambatan')
        ->and(pengelolaContoh()->notifications()->where('data->nomor', $terdampak->nomor)->sole()->data['url'])
        ->toContain(route('penyerahan.index', ['pilih' => $terdampak->nomor]))
        ->and($pemohonAman->notifications()->count())->toBe(0);
});

test('pengingat pengembalian dikirim sekali menjelang jadwal kembali', function () {
    $pemohonSegera = User::factory()->create();
    $segera = Peminjaman::factory()->status(StatusPeminjaman::SedangDipinjam)->create([
        'pemohon_id' => $pemohonSegera->id,
        'mulai' => now()->subHour(),
        'selesai' => now()->addMinutes(30),
    ]);
    $pemohonNanti = User::factory()->create();
    Peminjaman::factory()->status(StatusPeminjaman::SedangDipinjam)->create([
        'pemohon_id' => $pemohonNanti->id,
        'mulai' => now()->subHour(),
        'selesai' => now()->addMinutes(DemoData::MENIT_PENGINGAT + 60),
    ]);

    DemoData::pantauPeminjaman();
    DemoData::pantauPeminjaman();

    expect($pemohonSegera->notifications()->sole()->data['judul'])->toBe('Pengingat pengembalian')
        ->and($segera->fresh()->pengingat_dikirim_pada)->not->toBeNull()
        ->and($segera->fresh()->status)->toBe(StatusPeminjaman::SedangDipinjam)
        ->and($pemohonNanti->notifications()->count())->toBe(0);
});

test('pengelola menggeser jadwal atau mengganti unit pengajuan disetujui', function () {
    $unitAwal = Inventaris::factory()->create(['jumlah_total' => 1]);
    $unitPengganti = Inventaris::factory()->create(['jumlah_total' => 1]);
    $besok = now()->addDay()->startOfDay();
    $pemohon = User::factory()->create();
    $pengajuan = Peminjaman::factory()->status(StatusPeminjaman::Disetujui)->create([
        'pemohon_id' => $pemohon->id,
        'inventaris_id' => $unitAwal->id,
        'mulai' => $besok->copy()->setTime(9, 0),
        'selesai' => $besok->copy()->setTime(11, 0),
    ]);
    // Unit pengganti sudah dipakai orang lain pada jam yang sama.
    Peminjaman::factory()->status(StatusPeminjaman::Disetujui)->create([
        'inventaris_id' => $unitPengganti->id,
        'mulai' => $besok->copy()->setTime(9, 0),
        'selesai' => $besok->copy()->setTime(11, 0),
    ]);

    $this->actingAs(pengelolaContoh());

    $halaman = Livewire::test('pages::penyerahan.index', ['pilih' => $pengajuan->nomor])
        ->call('bukaUbahJadwal')
        ->assertSet('inventarisBaru', $unitAwal->id)
        ->set('inventarisBaru', $unitPengganti->id)
        ->call('simpanUbahJadwal')
        ->assertHasErrors(['alasanUbah'])
        ->set('alasanUbah', 'Disepakati dengan pemohon.')
        ->call('simpanUbahJadwal')
        ->assertHasErrors(['inventarisBaru']);

    expect($pengajuan->fresh()->inventaris_id)->toBe($unitAwal->id);

    $halaman->set('mulaiBaru', $besok->copy()->setTime(13, 0)->format('Y-m-d\TH:i'))
        ->set('selesaiBaru', $besok->copy()->setTime(15, 0)->format('Y-m-d\TH:i'))
        ->call('simpanUbahJadwal')
        ->assertHasNoErrors();

    expect($pengajuan->fresh())
        ->inventaris_id->toBe($unitPengganti->id)
        ->status->toBe(StatusPeminjaman::Disetujui)
        ->and($pengajuan->fresh()->mulai->format('H:i'))->toBe('13:00')
        ->and($pemohon->notifications()->sole()->data['pesan'])->toContain('Disepakati dengan pemohon.');
});
