
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('nip', 30)->unique();

            $table->enum('role', [
                'Pegawai',
                'AtasanKabag',
                'PengelolaInventaris'
            ])->default('Pegawai');

            $table->string('jabatan', 100)->nullable();

            $table->foreignId('unit_kerja_id')
                ->nullable()
                ->constrained('unit_kerjas')
                ->nullOnDelete();

            $table->boolean('aktif')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['unit_kerja_id']);
            $table->dropUnique(['nip']);

            $table->dropColumn([
                'nip',
                'role',
                'jabatan',
                'unit_kerja_id',
                'aktif'
            ]);
        });
    }
};
