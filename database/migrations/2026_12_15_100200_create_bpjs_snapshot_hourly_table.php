<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Riwayat tagihan per jam untuk grafik. Tetap disimpan saat pasien pulang, dibersihkan setelah 90 hari. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bpjs_snapshot_hourly', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('pendaftaran_id');
            $t->dateTime('jam')->index();
            $t->decimal('total', 15, 2)->default(0);
            $t->unique(['pendaftaran_id', 'jam']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bpjs_snapshot_hourly');
    }
};
