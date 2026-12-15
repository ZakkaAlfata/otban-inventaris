<?php

use App\Enums\Peran;
use App\Http\Controllers\UnduhLaporanController;
use App\Support\DemoData;
use Illuminate\Support\Facades\Route;

// Desain Figma tidak memiliki halaman sambutan: pengunjung langsung diarahkan ke Login.
Route::redirect('/', '/login')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('dashboard', 'pages::dashboard')->name('dashboard');

    // Peminjaman inventaris (SKPL Bab 4 & 5).
    Route::livewire('inventaris', 'pages::inventaris.index')->name('inventaris.index');
    Route::livewire('jadwal', 'pages::jadwal.index')->name('jadwal.index');
    Route::livewire('peminjaman', 'pages::peminjaman.index')->name('peminjaman.index');
    Route::livewire('peminjaman/ajukan', 'pages::peminjaman.create')->name('peminjaman.create');
    Route::livewire('peminjaman/{nomor}', 'pages::peminjaman.show')
        ->where('nomor', 'PGJ-[0-9]{4}-[0-9]{4}')
        ->name('peminjaman.show');
    Route::livewire('notifikasi', 'pages::notifikasi.index')->name('notifikasi.index');
    Route::livewire('profil', 'pages::profil')->name('profil');

    // Atasan/Kepala Bagian
    Route::livewire('persetujuan', 'pages::persetujuan.index')->name('persetujuan.index');

    // Pengelola Inventaris
    Route::livewire('inventaris/kelola', 'pages::inventaris.kelola')->name('inventaris.kelola');
    Route::livewire('penyerahan', 'pages::penyerahan.index')->name('penyerahan.index');
    Route::livewire('pengembalian', 'pages::pengembalian.index')->name('pengembalian.index');
    Route::livewire('keterlambatan', 'pages::keterlambatan.index')->name('keterlambatan.index');
    Route::livewire('laporan', 'pages::laporan.index')->name('laporan.index');
    Route::get('laporan/unduh/{format}', UnduhLaporanController::class)
        ->whereIn('format', ['pdf', 'excel'])
        ->name('laporan.unduh');
    Route::livewire('pengguna', 'pages::pengguna.index')->name('pengguna.index');

    // Uji coba lokal: hanya Pengelola Inventaris yang boleh mengembalikan data contoh.
    Route::post('data-contoh/reset', function () {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Peran::wajib(Peran::Pengelola);

        DemoData::reset();

        return redirect()->route('dashboard');
    })->name('data-contoh.reset');
});

require __DIR__.'/settings.php';
