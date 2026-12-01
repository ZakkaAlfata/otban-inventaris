<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Data kepegawaian & peran (SKPL class diagram: Pegawai — nip, role, jabatan, idUnitKerja, aktif).
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('nip', 18)->nullable()->unique()->after('id');
            $table->string('peran', 20)->default('pegawai')->after('password');
            $table->string('jabatan')->nullable()->after('peran');
            $table->foreignId('unit_kerja_id')->nullable()->after('jabatan')->constrained('unit_kerja')->nullOnDelete();
            $table->boolean('aktif')->default(true)->after('unit_kerja_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('unit_kerja_id');
            $table->dropUnique(['nip']);
            $table->dropColumn(['nip', 'peran', 'jabatan', 'aktif']);
        });
    }
};
