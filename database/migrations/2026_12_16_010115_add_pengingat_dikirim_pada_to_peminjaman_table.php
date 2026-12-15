<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Catat kapan pengingat pengembalian dikirim agar setiap peminjaman hanya diingatkan sekali.
     */
    public function up(): void
    {
        Schema::table('peminjaman', function (Blueprint $table) {
            $table->dateTime('pengingat_dikirim_pada')->nullable()->after('terlambat_menit');
        });
    }

    public function down(): void
    {
        Schema::table('peminjaman', function (Blueprint $table) {
            $table->dropColumn('pengingat_dikirim_pada');
        });
    }
};
