<?php

use App\Enums\StatusPeminjaman;
use App\Models\Inventaris;
use App\Models\Peminjaman;
use App\Models\User;
use App\Notifications\PeminjamanStatusNotification;
use App\Support\DemoData;
use Livewire\Livewire;

test('pengajuan baru mengirim notifikasi database kepada atasan di unit pemohon', function () {
    $pegawai = User::where('email', 'test@example.com')->firstOrFail();
    $atasan = User::where('email', 'siti@otban3.go.id')->firstOrFail();
    $pengelola = User::where('email', 'rudi@otban3.go.id')->firstOrFail();

    $this->actingAs($pegawai);

    $mulai = now()->addDays(30)->setTime(9, 0);
    $nomor = DemoData::tambahPengajuan([
        'inventaris_id' => 9,
        'jumlah' => 1,
        'mulai' => $mulai,
        'selesai' => $mulai->copy()->addHours(2),
        'kegiatan' => 'Uji notifikasi',
        'keperluan' => 'Memastikan notifikasi tersimpan di database',
    ]);

    $notifikasi = $atasan->notifications()->firstOrFail();

    expect($atasan->notifications()->count())->toBe(1)
        ->and($notifikasi->data['nomor'])->toBe($nomor)
        ->and($notifikasi->data['judul'])->toBe('Pengajuan baru menunggu persetujuan')
        ->and($notifikasi->data['url'])->toContain(route('persetujuan.index', ['pilih' => $nomor]))
        ->and($pengelola->notifications()->count())->toBe(0)
        ->and($pegawai->notifications()->count())->toBe(0);
});

test('persetujuan mengirim notifikasi kepada pemohon dan pengelola inventaris', function () {
    $pegawai = User::where('email', 'test@example.com')->firstOrFail();
    $atasan = User::where('email', 'siti@otban3.go.id')->firstOrFail();
    $pengelola = User::where('email', 'rudi@otban3.go.id')->firstOrFail();

    $inventaris = Inventaris::factory()->create();
    $peminjaman = Peminjaman::factory()->create([
        'nomor' => 'PGJ-2099-9011',
        'pemohon_id' => $pegawai->id,
        'unit_kerja_id' => $pegawai->unit_kerja_id,
        'inventaris_id' => $inventaris->id,
    ]);

    $this->actingAs($atasan);
    expect(DemoData::setujuiPengajuan($peminjaman->nomor, null))->toBeNull();

    expect($pegawai->notifications()->count())->toBe(1)
        ->and($pegawai->notifications()->first()->data['judul'])->toBe('Pengajuan disetujui')
        ->and($pengelola->notifications()->count())->toBe(1)
        ->and($pengelola->notifications()->first()->data['url'])
        ->toContain(route('penyerahan.index', ['pilih' => $peminjaman->nomor]))
        ->and($atasan->notifications()->count())->toBe(0);
});

test('penolakan mengirimkan alasan kepada pemohon', function () {
    $pegawai = User::where('email', 'test@example.com')->firstOrFail();
    $atasan = User::where('email', 'siti@otban3.go.id')->firstOrFail();

    $peminjaman = Peminjaman::factory()->create([
        'nomor' => 'PGJ-2099-9012',
        'pemohon_id' => $pegawai->id,
        'unit_kerja_id' => $pegawai->unit_kerja_id,
        'inventaris_id' => Inventaris::factory()->create()->id,
    ]);

    $this->actingAs($atasan);
    DemoData::ubahPeminjaman($peminjaman->nomor, [
        'status' => StatusPeminjaman::Ditolak,
        'keputusan' => now(),
        'alasan' => 'Jadwal penggunaan berbenturan.',
    ]);

    $notifikasi = $pegawai->notifications()->firstOrFail();

    expect($notifikasi->data['judul'])->toBe('Pengajuan ditolak')
        ->and($notifikasi->data['pesan'])->toContain('Jadwal penggunaan berbenturan.')
        ->and($notifikasi->data['url'])->toContain(route('peminjaman.show', ['nomor' => $peminjaman->nomor]));
});

test('notifikasi hanya dibaca oleh pemiliknya dan membuka halaman sesuai penerima', function () {
    $pegawai = User::where('email', 'test@example.com')->firstOrFail();
    $atasan = User::where('email', 'siti@otban3.go.id')->firstOrFail();

    $this->actingAs($pegawai);
    $mulai = now()->addDays(35)->setTime(9, 0);
    $nomor = DemoData::tambahPengajuan([
        'inventaris_id' => 9,
        'jumlah' => 1,
        'mulai' => $mulai,
        'selesai' => $mulai->copy()->addHours(2),
        'kegiatan' => 'Uji buka notifikasi',
        'keperluan' => 'Memastikan tautan notifikasi sesuai peran',
    ]);

    $notifikasi = $atasan->notifications()->firstOrFail();

    $this->actingAs($atasan);
    Livewire::test('pages::notifikasi.index')
        ->assertSee('Pengajuan baru menunggu persetujuan')
        ->call('buka', $notifikasi->id)
        ->assertRedirect(route('persetujuan.index', ['pilih' => $nomor]));

    expect($notifikasi->fresh()->read_at)->not->toBeNull();
    expect(fn () => Livewire::actingAs($pegawai)->test('pages::notifikasi.index')->call('buka', $notifikasi->id))
        ->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
});

test('menandai semua notifikasi sebagai telah dibaca', function () {
    $pegawai = User::where('email', 'test@example.com')->firstOrFail();

    $pegawai->notify(new PeminjamanStatusNotification(
        'Pemberitahuan satu',
        'Pesan satu.',
        'PGJ-2026-0015',
        'peminjaman.show',
        ['nomor' => 'PGJ-2026-0015'],
    ));
    $pegawai->notify(new PeminjamanStatusNotification(
        'Pemberitahuan dua',
        'Pesan dua.',
        'PGJ-2026-0015',
        'peminjaman.show',
        ['nomor' => 'PGJ-2026-0015'],
    ));

    $this->actingAs($pegawai);
    Livewire::test('pages::notifikasi.index')->call('tandaiSemuaDibaca');

    expect($pegawai->unreadNotifications()->count())->toBe(0)
        ->and($pegawai->readNotifications()->count())->toBe(2);
});
