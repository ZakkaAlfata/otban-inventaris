<?php

namespace App\Http\Middleware;

use App\Support\DemoData;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menjalankan pemantauan peminjaman paling sering sekali per menit saat aplikasi dibuka,
 * sehingga status Terlambat dan pengingat tetap berjalan walau penjadwal (schedule:work) tidak dinyalakan.
 *
 * Saat pengujian otomatis pemantauan tidak dijalankan di sini agar data uji tidak berubah mengikuti jam;
 * pengujian memanggil DemoData::pantauPeminjaman() secara langsung.
 */
class PantauPeminjamanBerkala
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->runningUnitTests() && $request->user() !== null && Cache::add('pantau-peminjaman', true, 60)) {
            DemoData::pantauPeminjaman();
        }

        return $next($request);
    }
}
