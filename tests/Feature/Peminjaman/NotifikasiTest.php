<?php

use App\Enums\Peran;
use App\Enums\StatusPeminjaman;
use App\Models\Inventaris;
use App\Models\Peminjaman;
use App\Models\UnitKerja;
use App\Models\User;
use App\Notifications\PeminjamanStatusNotification;
use App\Support\DemoData;
use Livewire\Livewire;

test('pengajuan baru mengirim notifikasi database kepada semua atasan yang aktif', function () {
    $pegawai = User::where('email', 'test@example.com')->firstOrFail();
    $atasan = User::where('email', 'siti@otban3.go.id')->firstOrFail();
    $pengelola = User::where('email', 'rudi@otban3.go.id')->firstOrFail();
    $unitLain = UnitKerja::where('id', '!=', $pegawai->unit_kerja_id)->firstOrFail();
    $atasanUnitLain = User::factory()->peran(Peran::Atasan)->create(['unit_kerja_id' => $unitLain->id]);
    $atasanNonaktif = User::factory()->peran(Peran::Atasan)->nonaktif()->create();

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
        ->and($atasanUnitLain->notifications()->where('data->nomor', $nomor)->count())->toBe(1)
        ->and($atasanNonaktif->notifications()->count())->toBe(0)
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

    $this->actingAs($pegawai);
    expect(DemoData::notifikasi()->contains('id', $notifikasi->id))->toBeFalse();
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

    $pegawai->refresh();

    expect($pegawai->unreadNotifications()->count())->toBe(0)
        ->and($pegawai->readNotifications()->count())->toBe(2);
});

test('reset menghapus notifikasi demo dan mempertahankan notifikasi operasional', function () {
    $pegawai = User::where('email', 'test@example.com')->firstOrFail();
    $atasan = User::where('email', 'siti@otban3.go.id')->firstOrFail();
    $pengelola = User::where('email', 'rudi@otban3.go.id')->firstOrFail();

    $this->actingAs($atasan);
    DemoData::ubahPeminjaman('PGJ-2026-0015', [
        'status' => StatusPeminjaman::Ditolak,
        'keputusan' => now(),
        'alasan' => 'Pengajuan demo ditolak untuk pengujian notifikasi.',
    ]);

    $inventarisOperasional = Inventaris::factory()->create();
    $peminjamanOperasional = Peminjaman::factory()->create([
        'nomor' => 'PGJ-2099-9013',
        'pemohon_id' => $pegawai->id,
        'unit_kerja_id' => $pegawai->unit_kerja_id,
        'inventaris_id' => $inventarisOperasional->id,
    ]);

    DemoData::ubahPeminjaman($peminjamanOperasional->nomor, [
        'status' => StatusPeminjaman::Ditolak,
        'keputusan' => now(),
        'alasan' => 'Transaksi operasional tetap dipertahankan.',
    ]);

    expect($pegawai->notifications()->count())->toBe(2);

    $this->actingAs($pengelola);
    DemoData::reset();

    expect($pegawai->notifications()->where('data->nomor', 'PGJ-2026-0015')->exists())->toBeFalse()
        ->and($pegawai->notifications()->where('data->nomor', 'PGJ-2099-9013')->exists())->toBeTrue();
});
