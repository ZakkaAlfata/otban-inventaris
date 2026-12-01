<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Barang/fasilitas yang dapat dipinjam (SKPL Tabel 4.15, aturan bisnis 3 & 7).
     *
     * jumlah_tidak_layak = unit yang rusak/dalam perbaikan sehingga tidak dihitung tersedia.
     */
    public function up(): void
    {
        Schema::create('inventaris', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 20)->unique();
            $table->string('nama');
            $table->foreignId('jenis_inventaris_id')->constrained('jenis_inventaris')->restrictOnDelete();
            $table->string('lokasi');
            $table->unsignedInteger('jumlah_total');
            $table->unsignedInteger('jumlah_tidak_layak')->default(0);
            $table->string('kondisi', 20)->default('baik');
            $table->string('status', 20)->default('tersedia');
            $table->boolean('aktif')->default(true);
            $table->timestamps();

            $table->index(['aktif', 'jenis_inventaris_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventaris');
    }
};
