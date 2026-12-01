<?php

use App\Enums\Peran;
use App\Enums\StatusPeminjaman;
use App\Models\Peminjaman;
use App\Models\User;
use Livewire\Livewire;

/*
 * Pengajuan dan keputusan tersimpan di database beserta riwayat statusnya.
 */

test('pengajuan baru tersimpan dengan nomor berurutan dan riwayat', function () {
    $pegawai = pegawaiContoh();
    $this->actingAs($pegawai);
    $lusa = today()->addDays(3);

    Livewire::test('pages::peminjaman.create')
        ->set('jenis', 'Peralatan Kantor')
        ->set('inventarisId', 9)
        ->set('mulai', $lusa->setTime(9, 0)->format('Y-m-d\TH:i'))
        ->set('selesai', $lusa->setTime(12, 0)->format('Y-m-d\TH:i'))
        ->set('jumlah', 20)
        ->set('kegiatan', 'Sosialisasi')
        ->set('keperluan', 'Kursi peserta')
        ->call('kirim')
        ->assertHasNoErrors()
        ->assertSet('terkirim', sprintf('PGJ-%s-%04d', now()->year, now()->year === 2026 ? 24 : 1));

    $baru = Peminjaman::query()->latest('id')->firstOrFail();

    expect($baru)
        ->pemohon_id->toBe($pegawai->id)
        ->unit_kerja_id->toBe($pegawai->unit_kerja_id)
        ->status->toBe(StatusPeminjaman::Menunggu)
        ->jumlah->toBe(20)
        ->and($baru->riwayatStatus->pluck('status')->all())->toBe([StatusPeminjaman::Menunggu]);
});

test('keputusan atasan mencatat pemutus dan riwayat, lalu terlihat oleh pemohon', function () {
    $atasan = User::factory()->peran(Peran::Atasan)->create();
    $this->actingAs($atasan);

    Livewire::test('pages::persetujuan.index', ['pilih' => 'PGJ-2026-0022'])
        ->set('catatan', 'Silakan ambil di gudang.')
        ->call('setujui')
        ->assertHasNoErrors();

    $p = Peminjaman::where('nomor', 'PGJ-2026-0022')->firstOrFail();
    expect($p)
        ->status->toBe(StatusPeminjaman::Disetujui)
        ->diputus_oleh_id->toBe($atasan->id)
        ->catatan_keputusan->toBe('Silakan ambil di gudang.')
        ->and($p->riwayatStatus->last())
        ->status->toBe(StatusPeminjaman::Disetujui)
        ->oleh_id->toBe($atasan->id);

    // Pemohon (Rudi) melihat status terbaru dari database, bukan dari sesi atasan.
    $this->actingAs(User::where('email', 'rudi@otban3.go.id')->firstOrFail())
        ->get('/peminjaman/PGJ-2026-0022')
        ->assertOk()
        ->assertSee('Disetujui')
        ->assertSee('Disetujui oleh '.$atasan->name);
});

test('persetujuan ditolak bila stok sudah habis dipakai pengajuan lain yang disetujui', function () {
    $this->actingAs(User::factory()->peran(Peran::Atasan)->create());

    // PGJ-2026-0023 (laptop 1 unit) dan PGJ-2026-0015 (laptop 2 unit) beririsan; sisa laptop pada periode itu 1 unit.
    Livewire::test('pages::persetujuan.index', ['pilih' => 'PGJ-2026-0023'])->call('setujui')->assertHasNoErrors();
    Livewire::test('pages::persetujuan.index', ['pilih' => 'PGJ-2026-0015'])->call('setujui')->assertHasErrors(['catatan']);

    expect(Peminjaman::where('nomor', 'PGJ-2026-0015')->firstOrFail()->status)->toBe(StatusPeminjaman::Menunggu);
});

test('ajukan ulang memakai nomor yang sama dan mengosongkan keputusan lama', function () {
    $this->actingAs(pegawaiContoh());
    $hari = today()->addDays(4);

    Livewire::test('pages::peminjaman.create', ['ulang' => 'PGJ-2026-0010'])
        ->set('mulai', $hari->setTime(13, 0)->format('Y-m-d\TH:i'))
        ->set('selesai', $hari->setTime(15, 0)->format('Y-m-d\TH:i'))
        ->call('kirim')
        ->assertHasNoErrors()
        ->assertSet('terkirim', 'PGJ-2026-0010');

    expect(Peminjaman::where('nomor', 'PGJ-2026-0010')->firstOrFail())
        ->status->toBe(StatusPeminjaman::Menunggu)
        ->alasan->toBeNull()
        ->keputusan_pada->toBeNull()
        ->diputus_oleh_id->toBeNull();
});
