<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Status Terlambat otomatis, peringatan keterlambatan, dan pengingat pengembalian (SKPL aturan bisnis 8 & 9).
Schedule::command('peminjaman:pantau')->everyMinute()->withoutOverlapping();
