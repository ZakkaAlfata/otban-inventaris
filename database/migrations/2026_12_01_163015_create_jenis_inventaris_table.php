<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kategori inventaris (SKPL class diagram: JenisInventaris). Prefiks dipakai untuk kode barang, mis. KD-01.
     */
    public function up(): void
    {
        Schema::create('jenis_inventaris', function (Blueprint $table) {
            $table->id();
            $table->string('nama')->unique();
            $table->string('prefiks_kode', 5)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jenis_inventaris');
    }
};
