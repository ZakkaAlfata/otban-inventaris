<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    /**
     * Tandai baris bawaan seeder agar reset tidak menyentuh data operasional.
     */
    public function up(): void
    {
        Schema::table('inventaris', function (Blueprint $table) {
            $table->boolean('is_demo')->default(false);
        });

        Schema::table('peminjaman', function (Blueprint $table) {
            $table->boolean('is_demo')->default(false);
        });

        // Backfill inventaris contoh yang sudah dibuat sebelum kolom penanda tersedia.
        $inventarisContoh = [
            ['KD-01', 'Kendaraan Dinas L 1234 XX'],
            ['KD-02', 'Kendaraan Dinas L 5678 XX'],
            ['EL-01', 'Proyektor Epson'],
            ['EL-02', 'Laptop Dinas 14 inci'],
            ['EL-03', 'Kamera Dokumentasi'],
            ['PK-01', 'Sound System Portabel'],
            ['PK-02', 'Tenda Kegiatan'],
            ['PO-01', 'Meja Lipat'],
            ['PO-02', 'Kursi Lipat'],
        ];

        foreach ($inventarisContoh as [$kode, $nama]) {
            DB::table('inventaris')
                ->where('kode', $kode)
                ->where('nama', $nama)
                ->update(['is_demo' => true]);
        }

        // Nomor-nomor ini merupakan fixture tetap dari PeminjamanSeeder.
        DB::table('peminjaman')
            ->whereIn('nomor', [
                'PGJ-2026-0005',
                'PGJ-2026-0006',
                'PGJ-2026-0008',
                'PGJ-2026-0009',
                'PGJ-2026-0010',
                'PGJ-2026-0011',
                'PGJ-2026-0012',
                'PGJ-2026-0013',
                'PGJ-2026-0014',
                'PGJ-2026-0015',
                'PGJ-2026-0016',
                'PGJ-2026-0017',
                'PGJ-2026-0018',
                'PGJ-2026-0019',
                'PGJ-2026-0021',
                'PGJ-2026-0022',
                'PGJ-2026-0023',
            ])
            ->update(['is_demo' => true]);
    }

    public function down(): void
    {
        Schema::table('peminjaman', function (Blueprint $table) {
            $table->dropColumn('is_demo');
        });

        Schema::table('inventaris', function (Blueprint $table) {
            $table->dropColumn('is_demo');
        });
    }
};
