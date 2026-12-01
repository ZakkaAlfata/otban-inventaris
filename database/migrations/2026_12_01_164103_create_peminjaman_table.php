<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pengajuan peminjaman beserta keputusan, penyerahan, dan pengembalian (SKPL Bab 4, aturan bisnis 3–10).
     */
    public function up(): void
    {
        Schema::create('peminjaman', function (Blueprint $table) {
            $table->id();
            $table->string('nomor', 20)->unique();
            $table->foreignId('pemohon_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('unit_kerja_id')->nullable()->constrained('unit_kerja')->nullOnDelete();
            $table->foreignId('inventaris_id')->constrained('inventaris')->restrictOnDelete();
            $table->unsignedInteger('jumlah');
            $table->dateTime('mulai');
            $table->dateTime('selesai');
            $table->string('kegiatan', 150);
            $table->string('keperluan', 500);
            $table->string('status', 30)->index();
            $table->dateTime('diajukan_pada');
            $table->text('alasan')->nullable();

            $table->foreignId('diputus_oleh_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('keputusan_pada')->nullable();
            $table->text('catatan_keputusan')->nullable();

            $table->dateTime('diserahkan_pada')->nullable();
            $table->unsignedInteger('jumlah_diserahkan')->nullable();
            $table->string('kondisi_serah', 20)->nullable();
            $table->string('kelengkapan_serah', 50)->nullable();
            $table->text('catatan_serah')->nullable();
            $table->foreignId('petugas_serah_id')->nullable()->constrained('users')->nullOnDelete();

            $table->dateTime('dikembalikan_pada')->nullable();
            $table->unsignedInteger('jumlah_kembali')->nullable();
            $table->string('kondisi_kembali', 20)->nullable();
            $table->string('kelengkapan_kembali', 50)->nullable();
            $table->text('catatan_kembali')->nullable();
            $table->foreignId('petugas_kembali_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('waktu_dicatat')->nullable();
            $table->text('alasan_backdate')->nullable();
            $table->unsignedInteger('terlambat_menit')->nullable();

            $table->string('dibatalkan_oleh', 30)->nullable();
            $table->dateTime('dibatalkan_pada')->nullable();
            $table->timestamps();

            // Pencarian jadwal beririsan per inventaris (SKPL aturan bisnis 4).
            $table->index(['inventaris_id', 'status', 'mulai']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('peminjaman');
    }
};
