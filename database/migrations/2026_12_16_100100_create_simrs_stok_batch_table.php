<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sisa stok per batch yang punya tanggal kedaluwarsa (salinan SIMRS). Isi diganti penuh oleh simrs:sync-stok. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('simrs_stok_batch', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('ruangan_id');
            $t->unsignedBigInteger('obatalkes_id');
            $t->string('nama', 255)->nullable();
            $t->string('nobatch', 100)->nullable();
            $t->date('tglkadaluarsa')->index();
            $t->decimal('sisa', 15, 2);
            $t->dateTime('synced_at');
            $t->index(['ruangan_id', 'obatalkes_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('simrs_stok_batch');
    }
};
