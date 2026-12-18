<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * simrs_stok mengikuti view infostokobatalkes_v (layar Informasi Stok SIMRS): stok = Stok Total, ditambah dipesan, tersedia,
 * min/maks, harga, dan VEN. minimalstok (obatalkes_m) diganti min_stok dari view. Isi diganti penuh oleh simrs:sync-stok.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('simrs_stok', function (Blueprint $t) {
            $t->decimal('dipesan', 15, 2)->default(0)->after('stok');
            $t->decimal('tersedia', 15, 2)->default(0)->after('dipesan');
            $t->decimal('min_stok', 15, 2)->nullable()->after('tersedia');
            $t->decimal('maks_stok', 15, 2)->nullable()->after('min_stok');
            $t->decimal('harga', 18, 2)->nullable()->after('maks_stok');
            $t->string('ven', 60)->nullable()->after('harga');
        });
        Schema::table('simrs_stok', function (Blueprint $t) {
            $t->dropColumn('minimalstok');
        });
    }

    public function down(): void
    {
        Schema::table('simrs_stok', function (Blueprint $t) {
            $t->decimal('minimalstok', 15, 2)->nullable();
        });
        Schema::table('simrs_stok', function (Blueprint $t) {
            $t->dropColumn(['dipesan', 'tersedia', 'min_stok', 'maks_stok', 'harga', 'ven']);
        });
    }
};
