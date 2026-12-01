<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Struktur organisasi OTBAN III: Kantor → Bagian/Bidang → Subbagian/Seksi (relasi induk pada tabel yang sama).
     */
    public function up(): void
    {
        Schema::create('unit_kerja', function (Blueprint $table) {
            $table->id();
            $table->string('nama')->unique();
            $table->string('jenis', 20);
            $table->foreignId('induk_id')->nullable()->constrained('unit_kerja')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_kerja');
    }
};
