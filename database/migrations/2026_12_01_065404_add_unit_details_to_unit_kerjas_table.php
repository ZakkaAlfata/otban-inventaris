
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('unit_kerjas', function (Blueprint $table) {
            $table->string('nama_unit', 150);

            $table->enum('jenis_unit', [
                'Kantor',
                'Bagian',
                'Bidang',
                'Subbagian',
                'Seksi'
            ]);

            $table->foreignId('id_induk')
                ->nullable()
                ->constrained('unit_kerjas')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('unit_kerjas', function (Blueprint $table) {
            $table->dropForeign(['id_induk']);

            $table->dropColumn([
                'nama_unit',
                'jenis_unit',
                'id_induk'
            ]);
        });
    }
};
