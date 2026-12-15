<?php

use App\Models\User;
use Database\Seeders\InventarisSeeder;
use Database\Seeders\PeminjamanSeeder;
use Database\Seeders\PenggunaSeeder;
use Database\Seeders\UnitKerjaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

// Tes alur peminjaman memakai data contoh yang sama dengan `php artisan db:seed`.
pest()->beforeEach(function () {
    $this->seed([UnitKerjaSeeder::class, PenggunaSeeder::class, InventarisSeeder::class, PeminjamanSeeder::class]);
})->in('Feature/Peminjaman');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Pegawai contoh (test@example.com) pemilik pengajuan PGJ-2026-0005/0008/0010/0012/0014/0015.
 */
function pegawaiContoh(): User
{
    return User::where('email', 'test@example.com')->firstOrFail();
}

function pengelolaContoh(): User
{
    return User::where('email', 'rudi@otban3.go.id')->firstOrFail();
}
