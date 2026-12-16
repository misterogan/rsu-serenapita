<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Saldo stok obat/alkes per ruangan (salinan SIMRS). Isi diganti penuh oleh simrs:sync-stok. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('simrs_stok', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('ruangan_id');
            $t->string('ruangan_nama', 120)->nullable();
            $t->unsignedBigInteger('obatalkes_id');
            $t->string('kode', 60)->nullable();
            $t->string('nama', 255)->nullable();
            $t->string('jenis', 120)->nullable();
            $t->string('satuan', 60)->nullable();
            $t->decimal('stok', 15, 2)->default(0);
            $t->decimal('pakai_30hari', 15, 2)->default(0);
            $t->decimal('per_hari', 15, 4)->default(0);
            $t->decimal('sisa_hari', 15, 2)->nullable();
            $t->string('status', 20)->index();
            $t->decimal('minimalstok', 15, 2)->nullable();
            $t->boolean('is_highalert')->default(false);
            $t->boolean('is_narcotic')->default(false);
            $t->dateTime('synced_at');
            $t->unique(['ruangan_id', 'obatalkes_id'], 'simrs_stok_unik');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('simrs_stok');
    }
};
