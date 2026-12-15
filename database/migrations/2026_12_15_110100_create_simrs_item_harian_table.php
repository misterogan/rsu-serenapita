<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Rekap harian tindakan dan obat/alkes dari SIMRS, untuk top 10 di tab Biaya. Diisi simrs:sync-kunjungan. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('simrs_item_harian', function (Blueprint $t) {
            $t->id();
            $t->date('tanggal');
            $t->unsignedInteger('carabayar_id')->default(0);
            $t->unsignedInteger('instalasi_id')->default(0);
            $t->string('jenis', 10);
            $t->unsignedBigInteger('item_id');
            $t->string('item_nama', 255)->nullable();
            $t->string('groupinacbg_nama', 120)->nullable();
            $t->decimal('qty', 15, 2)->default(0);
            $t->decimal('nilai', 15, 2)->default(0);
            $t->unique(['tanggal', 'carabayar_id', 'instalasi_id', 'jenis', 'item_id'], 'simrs_item_harian_unik');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('simrs_item_harian');
    }
};
