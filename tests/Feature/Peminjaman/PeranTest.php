<?php

use App\Enums\KondisiInventaris;
use App\Enums\Peran;
use App\Enums\StatusInventaris;
use App\Enums\StatusPeminjaman;
use App\Models\Inventaris;
use App\Models\JenisInventaris;
use App\Models\Peminjaman;
use App\Models\UnitKerja;
use App\Models\User;
use App\Support\DemoData;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use Symfony\Component\HttpKernel\Exception\HttpException;

/*
 * Akses per peran (kolom peran di tabel users) dan alur antarperan: Atasan menyetujui, Pengelola menyerahkan & menerima kembali.
 */

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

function sebagai(Peran $peran): User
{
    $pengguna = User::factory()->peran($peran)->create();
    test()->actingAs($pengguna);

    return $pengguna;
}

dataset('halaman atasan & pengelola', [
    'persetujuan' => ['/persetujuan', Peran::Atasan, 'Persetujuan Pengajuan'],
    'kelola inventaris' => ['/inventaris/kelola', Peran::Pengelola, 'Kelola Inventaris'],
    'penyerahan' => ['/penyerahan', Peran::Pengelola, 'Penyerahan Inventaris'],
    'pengembalian' => ['/pengembalian', Peran::Pengelola, 'Pengembalian Inventaris'],
    'laporan' => ['/laporan', Peran::Pengelola, 'Ringkasan Peminjaman'],
    'pengguna' => ['/pengguna', Peran::Pengelola, 'Kelola Data Pengguna'],
]);

test('halaman khusus peran ditolak untuk pegawai', function (string $url) {
    $this->get($url)->assertForbidden();
})->with('halaman atasan & pengelola');

test('halaman khusus peran dapat dibuka oleh perannya', function (string $url, Peran $peran, string $judul) {
    sebagai($peran);
    $this->get($url)->assertOk()->assertSee($judul);
})->with('halaman atasan & pengelola');

test('dashboard dan menu mengikuti peran akun', function () {
    sebagai(Peran::Atasan);
    $this->get('/dashboard')->assertSee('Dashboard Atasan/Kepala Bagian')->assertSee('Persetujuan');

    sebagai(Peran::Pengelola);
    $this->get('/dashboard')->assertSee('Dashboard Pengelola Inventaris')->assertSee('Aktivitas Terbaru')->assertSee('Data Pengguna');
});

test('atasan menyetujui pengajuan yang stoknya tersedia', function () {
    sebagai(Peran::Atasan);

    Livewire::test('pages::persetujuan.index', ['pilih' => 'PGJ-2026-0022'])
        ->assertSee('tersedia pada rentang waktu yang diminta')
        ->call('setujui')
        ->assertHasNoErrors();

    expect(DemoData::peminjamanByNomor('PGJ-2026-0022')['status'])->toBe(StatusPeminjaman::Disetujui);
});

test('atasan tidak dapat menyetujui bila jadwal beririsan', function () {
    sebagai(Peran::Atasan);

    // Kendaraan L 1234 XX sedang dipakai Bidang P2B pukul 08.00–15.00, diajukan lagi 13.00–17.00.
    Livewire::test('pages::persetujuan.index', ['pilih' => 'PGJ-2026-0021'])
        ->assertSee('tidak mencukupi')
        ->call('setujui')
        ->assertHasErrors(['catatan']);

    expect(DemoData::peminjamanByNomor('PGJ-2026-0021')['status'])->toBe(StatusPeminjaman::Menunggu);
});

test('penolakan wajib disertai alasan', function () {
    sebagai(Peran::Atasan);

    Livewire::test('pages::persetujuan.index', ['pilih' => 'PGJ-2026-0021'])
        ->call('tolak')
        ->assertHasErrors(['catatan'])
        ->set('catatan', 'Kendaraan sudah dipakai Bidang P2B.')
        ->call('tolak')
        ->assertHasNoErrors();

    expect(DemoData::peminjamanByNomor('PGJ-2026-0021'))
        ->status->toBe(StatusPeminjaman::Ditolak)
        ->alasan->toBe('Kendaraan sudah dipakai Bidang P2B.');
});

test('atasan juga memutus pengajuan miliknya sendiri', function () {
    sebagai(Peran::Atasan);

    Livewire::test('pages::persetujuan.index', ['pilih' => 'PGJ-2026-0015'])
        ->assertSee('PGJ-2026-0015')
        ->set('catatan', 'Stok laptop tidak mencukupi.')
        ->call('tolak')
        ->assertHasNoErrors();

    expect(DemoData::peminjamanByNomor('PGJ-2026-0015')['status'])->toBe(StatusPeminjaman::Ditolak);
});

test('pengelola mencatat penyerahan lalu pengembalian terlambat', function () {
    sebagai(Peran::Pengelola);

    Livewire::test('pages::penyerahan.index', ['pilih' => 'PGJ-2026-0018'])
        ->assertSet('jumlah', 6)
        ->set('jumlah', 7)
        ->set('kondisi', 'Baik')
        ->set('kelengkapan', 'Lengkap')
        ->call('simpan')
        ->assertHasErrors(['jumlah'])
        ->set('jumlah', 5)
        ->call('simpan')
        ->assertHasErrors(['catatan'])
        ->set('catatan', 'Satu meja kakinya patah, tidak diserahkan.')
        ->call('simpan')
        ->assertHasNoErrors();

    expect(DemoData::peminjamanByNomor('PGJ-2026-0018'))
        ->status->toBe(StatusPeminjaman::SedangDipinjam)
        ->jumlah_diserahkan->toBe(5);

    // Peminjaman PGJ-2026-0011 terlambat sejak kemarin.
    Livewire::test('pages::pengembalian.index', ['pilih' => 'PGJ-2026-0011'])
        ->assertSet('jumlah', 2)
        ->assertSee('Terlambat ·')
        ->set('kondisi', 'Baik')
        ->set('kelengkapan', 'Lengkap')
        ->call('simpan')
        ->assertHasNoErrors();

    $p = DemoData::peminjamanByNomor('PGJ-2026-0011');
    expect($p['status'])->toBe(StatusPeminjaman::Selesai)
        ->and($p['terlambat_menit'])->toBeGreaterThan(0)
        ->and($p['petugas_kembali'])->toBe(auth()->user()->name);
});

test('pencatatan mundur wajib disertai alasan', function () {
    sebagai(Peran::Pengelola);

    Livewire::test('pages::pengembalian.index', ['pilih' => 'PGJ-2026-0013'])
        ->set('waktu', '07:55')
        ->set('tanggal', now()->format('Y-m-d'))
        ->set('waktu', now()->subHour()->format('H:i'))
        ->set('kondisi', 'Baik')
        ->set('kelengkapan', 'Lengkap')
        ->call('simpan')
        ->assertHasErrors(['alasanBackdate']);
})->skip(fn () => now()->hour < 9, 'Butuh waktu kembali setelah penyerahan pukul 07.50.');

test('barang rusak saat penyerahan membatalkan pengajuan', function () {
    sebagai(Peran::Pengelola);

    Livewire::test('pages::penyerahan.index', ['pilih' => 'PGJ-2026-0017'])
        ->set('kondisi', 'Rusak Berat')
        ->call('laporkanRusak')
        ->assertHasErrors(['alasanBatal'])
        ->set('alasanBatal', 'Lensa kamera retak.')
        ->call('laporkanRusak')
        ->assertHasNoErrors();

    expect(DemoData::peminjamanByNomor('PGJ-2026-0017'))->status->toBe(StatusPeminjaman::Dibatalkan)
        ->and(Inventaris::find(5))
        ->kondisi->toBe(KondisiInventaris::RusakBerat)
        ->status->toBe(StatusInventaris::Perbaikan)
        ->jumlah_tidak_layak->toBe(1);
});

test('pengelola menambah, mengubah, dan menonaktifkan inventaris', function () {
    sebagai(Peran::Pengelola);
    $elektronik = JenisInventaris::where('nama', 'Perangkat Elektronik')->firstOrFail();

    Livewire::test('pages::inventaris.kelola')
        ->set('nama', 'Printer Portabel')
        ->set('jenis', (string) $elektronik->id)
        ->set('jumlah', 2)
        ->set('lokasi', 'Ruang TIK')
        ->call('simpan')
        ->assertHasNoErrors()
        ->assertSee('Printer Portabel');

    $printer = Inventaris::where('nama', 'Printer Portabel')->firstOrFail();
    expect($printer)->kode->toBe('EL-04')->jumlahLayak()->toBe(2);

    // Kondisi rusak otomatis membuat barang tidak tersedia dan seluruh unit tidak layak.
    Livewire::test('pages::inventaris.kelola')
        ->call('ubah', $printer->id)
        ->set('kondisi', 'rusak_ringan')
        ->call('simpan')
        ->assertHasNoErrors();

    expect($printer->fresh())
        ->status->toBe(StatusInventaris::TidakTersedia)
        ->jumlahLayak()->toBe(0)
        ->and(DemoData::tersedia($printer->id, now()->toImmutable(), now()->toImmutable()->addHour()))->toBe(0);

    Livewire::test('pages::inventaris.kelola')->call('ubahAktif', $printer->id, false);
    expect(DemoData::inventaris()->has($printer->id))->toBeFalse()
        ->and(DemoData::inventaris(termasukNonaktif: true)->has($printer->id))->toBeTrue();
});

test('pengelola menambah pengguna dengan NIP unik dan password sementara', function () {
    sebagai(Peran::Pengelola);
    $lain = User::where('email', 'andi@otban3.go.id')->firstOrFail();
    $unit = UnitKerja::factory()->create();

    $komponen = Livewire::test('pages::pengguna.index')
        ->set('nip', $lain->nip)
        ->set('nama', 'Dewi')
        ->set('email', 'dewi@otban3.go.id')
        ->set('unit', (string) $unit->id)
        ->set('jabatan', 'Staf Pelaksana')
        ->set('peran', 'atasan')
        ->call('simpan')
        ->assertHasErrors(['nip'])
        ->set('nip', '199105062016041006')
        ->call('simpan')
        ->assertHasNoErrors()
        ->assertSee('dewi@otban3.go.id');

    $dewi = User::where('email', 'dewi@otban3.go.id')->firstOrFail();
    expect($dewi)
        ->nip->toBe('199105062016041006')
        ->peran->toBe(Peran::Atasan)
        ->unit_kerja_id->toBe($unit->id)
        ->and(Hash::check($komponen->get('passwordSementara'), $dewi->password))->toBeTrue();
});

test('pengelola mereset password dan menonaktifkan akun', function () {
    sebagai(Peran::Pengelola);
    $pegawai = User::factory()->create();

    $komponen = Livewire::test('pages::pengguna.index')
        ->call('ubah', $pegawai->id)
        ->call('resetPassword');

    expect(Hash::check($komponen->get('passwordSementara'), $pegawai->fresh()->password))->toBeTrue();

    $komponen->call('ubahAktif', $pegawai->id);
    expect($pegawai->fresh()->aktif)->toBeFalse();
});

test('pengelola tidak dapat menonaktifkan atau mengubah role akunnya sendiri', function () {
    $saya = sebagai(Peran::Pengelola);
    $saya->update(['unit_kerja_id' => UnitKerja::factory()->create()->id]);

    Livewire::test('pages::pengguna.index')
        ->call('ubahAktif', $saya->id)
        ->call('ubah', $saya->id)
        ->set('peran', 'pegawai')
        ->call('simpan')
        ->assertHasNoErrors();

    expect($saya->fresh())->aktif->toBeTrue()->peran->toBe(Peran::Pengelola);
});

test('laporan dapat diunduh sebagai xlsx', function () {
    sebagai(Peran::Pengelola);

    $respon = $this->get(route('laporan.unduh', ['format' => 'excel', 'jenis' => 'daftar']));
    $respon->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
        ->assertDownload();

    // Baca kembali berkasnya untuk memastikan isi laporan benar.
    $reader = new Reader;
    $reader->open($respon->baseResponse->getFile()->getPathname());
    $teks = '';
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $teks .= implode('|', $row->toArray())."\n";
        }
    }
    $reader->close();

    expect($teks)->toContain('Daftar Peminjaman')->toContain('PGJ-2026-0013')->toContain('Sedang Dipinjam');
});

test('laporan dapat diunduh sebagai pdf', function () {
    sebagai(Peran::Pengelola);

    $respon = $this->get(route('laporan.unduh', ['format' => 'pdf', 'jenis' => 'rekap_unit']));
    $respon->assertOk()->assertHeader('content-type', 'application/pdf')->assertDownload();

    expect($respon->getContent())->toStartWith('%PDF-');
});

test('pegawai tidak dapat mengunduh laporan', function () {
    $this->get(route('laporan.unduh', ['format' => 'excel']))->assertForbidden();
});

test('reset hanya memulihkan data demo dan mempertahankan transaksi operasional', function () {
    $pengelola = User::where('email', 'rudi@otban3.go.id')->firstOrFail();
    $this->actingAs($pengelola);

    $inventarisDemo = Inventaris::query()->findOrFail(4);
    $inventarisDemo->update([
        'nama' => 'Laptop demo yang sedang digunakan',
        'jumlah_total' => 8,
    ]);

    // Transaksi nyata yang memakai inventaris demo harus ikut melindungi inventaris tersebut.
    $peminjamanNyataPadaInventarisDemo = Peminjaman::factory()->create([
        'nomor' => 'PGJ-2099-9001',
        'inventaris_id' => $inventarisDemo->id,
    ]);

    $inventarisNyata = Inventaris::factory()->create(['nama' => 'Printer operasional']);
    $peminjamanNyata = Peminjaman::factory()->create([
        'nomor' => 'PGJ-2099-9002',
        'inventaris_id' => $inventarisNyata->id,
    ]);

    // Simulasikan inventaris operasional yang kebetulan memakai ID fixture demo.
    $inventarisIdBentrok = Inventaris::query()->findOrFail(5);
    $inventarisIdBentrok->forceFill([
        'nama' => 'Kamera dokumentasi operasional',
        'is_demo' => false,
    ])->save();

    DemoData::reset();

    expect($peminjamanNyataPadaInventarisDemo->fresh())->not->toBeNull();
    expect($peminjamanNyataPadaInventarisDemo->fresh()->is_demo)->toBeFalse();
    expect($peminjamanNyata->fresh())->not->toBeNull();
    expect($peminjamanNyata->fresh()->is_demo)->toBeFalse();
    expect($inventarisDemo->fresh())
        ->nama->toBe('Laptop demo yang sedang digunakan')
        ->jumlah_total->toBe(8);
    expect($inventarisNyata->fresh())
        ->nama->toBe('Printer operasional')
        ->is_demo->toBeFalse();
    expect($inventarisIdBentrok->fresh())
        ->nama->toBe('Kamera dokumentasi operasional')
        ->is_demo->toBeFalse();
    expect(Peminjaman::query()
        ->where('inventaris_id', $inventarisDemo->id)
        ->where('is_demo', true)
        ->exists())->toBeFalse();
    expect(Peminjaman::query()
        ->where('inventaris_id', $inventarisIdBentrok->id)
        ->where('is_demo', true)
        ->exists())->toBeFalse();
    expect(DemoData::peminjamanByNomor('PGJ-2026-0022')['status'])
        ->toBe(StatusPeminjaman::Menunggu);
});

test('reset data contoh hanya dapat dijalankan Pengelola di lingkungan lokal atau testing', function () {
    $pegawai = User::where('email', 'test@example.com')->firstOrFail();
    $this->actingAs($pegawai)
        ->post(route('data-contoh.reset'))
        ->assertForbidden();

    $this->get('/dashboard')->assertDontSee('Reset data contoh');

    // Lapisan layanan juga harus menolak akses langsung, bukan hanya melalui route.
    expect(fn () => DemoData::reset())->toThrow(HttpException::class);

    $atasan = User::where('email', 'siti@otban3.go.id')->firstOrFail();
    $this->actingAs($atasan)
        ->post(route('data-contoh.reset'))
        ->assertForbidden();

    $this->get('/dashboard')->assertDontSee('Reset data contoh');

    $pengelola = User::where('email', 'rudi@otban3.go.id')->firstOrFail();
    $this->actingAs($pengelola);
    $this->get('/dashboard')->assertSee('Reset data contoh');

    DemoData::ubahPeminjaman('PGJ-2026-0015', ['status' => StatusPeminjaman::Dibatalkan]);
    $this->post(route('data-contoh.reset'))->assertRedirect(route('dashboard'));

    expect(DemoData::peminjamanByNomor('PGJ-2026-0015')['status'])->toBe(StatusPeminjaman::Menunggu);
});
