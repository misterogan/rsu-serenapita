<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Snapshot tagihan berjalan pasien BPJS rawat inap yang masih dirawat, 1 baris per pendaftaran. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bpjs_snapshots', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('pendaftaran_id')->unique();
            $t->unsignedBigInteger('pasienadmisi_id')->index();
            $t->string('no_rm', 30)->nullable();
            $t->string('inisial', 12)->nullable();
            $t->string('ruangan', 120)->nullable()->index();
            $t->unsignedInteger('kelaspelayanan_id')->nullable();
            $t->string('kelas', 100)->nullable();
            $t->string('hak_kelas', 20)->nullable();
            $t->string('dpjp', 150)->nullable();
            $t->dateTime('tgl_admisi')->nullable();
            $t->unsignedInteger('lama_rawat')->default(0);
            $t->decimal('tagihan_tindakan', 15, 2)->default(0);
            $t->decimal('tagihan_obat', 15, 2)->default(0);
            $t->decimal('total', 15, 2)->default(0);
            $t->string('pembanding', 10)->nullable(); // inacbg | tier | null
            $t->decimal('estimasi', 15, 2)->nullable();
            $t->decimal('waspada', 15, 2)->nullable();
            $t->decimal('batas', 15, 2)->nullable();
            $t->decimal('persen', 8, 2)->nullable();
            $t->string('status', 10)->index(); // merah | kuning | hijau | abu
            $t->boolean('perlu_cek')->default(false);
            $t->json('rincian')->nullable();
            $t->dateTime('synced_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bpjs_snapshots');
    }
};
