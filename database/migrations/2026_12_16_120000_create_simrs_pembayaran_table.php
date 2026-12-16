<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Pembayaran kasir SIMRS (1 baris per pembayaran), tanpa nama/no RM. Diisi simrs:sync-kunjungan. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('simrs_pembayaran', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('pembayaranpelayanan_id')->unique();
            $t->string('no_pembayaran', 60)->nullable();
            $t->dateTime('tgl_pembayaran')->index();
            $t->unsignedBigInteger('pendaftaran_id')->nullable()->index();
            $t->unsignedBigInteger('penjualanresep_id')->nullable();
            $t->unsignedInteger('carabayar_id')->nullable()->index();
            $t->string('carabayar_nama', 100)->nullable();
            $t->unsignedInteger('penjamin_id')->nullable();
            $t->decimal('total_biayatindakan', 15, 2)->default(0);
            $t->decimal('total_biayaoa', 15, 2)->default(0);
            $t->decimal('total_discount', 15, 2)->default(0);
            $t->decimal('total_subsidiasuransi', 15, 2)->default(0);
            $t->unsignedInteger('instalasi_akhir_id')->nullable()->index(); // untuk filter instalasi; null = Farmasi
            $t->string('instalasi_akhir', 100)->nullable();
            $t->dateTime('synced_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('simrs_pembayaran');
    }
};
