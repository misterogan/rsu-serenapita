<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Jumlah baris ganda view (setting rak konfigrak_m dobel) per ruangan × obat pada sync terakhir. */
    public function up(): void
    {
        Schema::table('simrs_stok', function (Blueprint $t) {
            $t->unsignedSmallInteger('setting_ganda')->default(0)->after('ven');
        });
    }

    public function down(): void
    {
        Schema::table('simrs_stok', function (Blueprint $t) {
            $t->dropColumn('setting_ganda');
        });
    }
};
