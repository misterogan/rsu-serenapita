<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Salinan ringkas kunjungan SIMRS (1 baris per pendaftaran), tanpa nama/no RM/NIK. Diisi simrs:sync-kunjungan. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('simrs_kunjungan', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('pendaftaran_id')->unique();
            $t->dateTime('tgl_pendaftaran')->index();
            $t->unsignedInteger('instalasi_id')->nullable()->index();
            $t->string('instalasi_nama', 100)->nullable();
            $t->unsignedInteger('ruangan_daftar_id')->nullable();
            $t->string('ruangan_daftar_nama', 120)->nullable();
            $t->unsignedInteger('carabayar_id')->nullable()->index();
            $t->string('carabayar_nama', 100)->nullable();
            $t->unsignedBigInteger('dokter_id')->nullable();
            $t->string('dokter_nama', 150)->nullable();
            $t->boolean('is_batal')->default(false);
            $t->unsignedBigInteger('pasienadmisi_id')->nullable();
            $t->dateTime('tgl_admisi')->nullable()->index();
            $t->dateTime('tgl_pulang')->nullable()->index();
            $t->unsignedInteger('ruangan_ranap_id')->nullable()->index();
            $t->string('ruangan_ranap_nama', 120)->nullable();
            $t->unsignedInteger('kelas_ranap_id')->nullable();
            $t->string('kelas_ranap_nama', 100)->nullable();
            $t->unsignedBigInteger('dpjp_id')->nullable();
            $t->string('dpjp_nama', 150)->nullable();
            $t->unsignedInteger('lama_rawat_hari')->nullable();
            $t->string('carakeluar_nama', 100)->nullable();
            $t->boolean('is_meninggal')->default(false);
            $t->string('hak_kelas', 20)->nullable();
            $t->boolean('naik_kelas')->default(false);
            $t->boolean('ada_sep')->default(false);
            $t->string('diag_kode', 20)->nullable();
            $t->string('diag_nama', 255)->nullable();
            $t->decimal('total_tindakan', 15, 2)->default(0);
            $t->decimal('total_obat', 15, 2)->default(0);
            $t->decimal('total', 15, 2)->default(0);
            $t->json('rincian')->nullable();
            $t->decimal('estimasi', 15, 2)->nullable();
            $t->string('status_tier', 10)->nullable();
            $t->decimal('persen_batas', 8, 2)->nullable();
            $t->dateTime('synced_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('simrs_kunjungan');
    }
};
