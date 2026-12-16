<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Status periksa, penanda pasien anonim (SHA-256), dan sumber diagnosa utama. Terisi pada sync berikutnya. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('simrs_kunjungan', function (Blueprint $t) {
            $t->char('pasien_hash', 64)->nullable()->after('pendaftaran_id');
            $t->string('status_periksa', 20)->nullable()->after('dokter_nama');
            $t->string('diag_sumber', 20)->nullable()->after('diag_nama');
        });
    }

    public function down(): void
    {
        Schema::table('simrs_kunjungan', fn (Blueprint $t) => $t->dropColumn(['pasien_hash', 'status_periksa', 'diag_sumber']));
    }
};
