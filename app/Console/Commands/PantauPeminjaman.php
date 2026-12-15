<?php

namespace App\Console\Commands;

use App\Support\DemoData;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('peminjaman:pantau')]
#[Description('Tandai peminjaman Terlambat, beri tahu peminjam berikutnya yang terdampak, dan kirim pengingat pengembalian')]
class PantauPeminjaman extends Command
{
    public function handle(): int
    {
        $hasil = DemoData::pantauPeminjaman();

        $this->info("Terlambat: {$hasil['terlambat']} · Pengajuan terdampak: {$hasil['terdampak']} · Pengingat terkirim: {$hasil['diingatkan']}");

        return self::SUCCESS;
    }
}
