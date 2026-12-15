<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tier biaya sementara RS per kelas pelayanan SIMRS (pembanding bila estimasi INA-CBG belum ada). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bpjs_tier_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('kelaspelayanan_id')->unique();
            $t->string('kelas', 100);
            $t->decimal('waspada', 15, 2)->nullable();
            $t->decimal('batas', 15, 2)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bpjs_tier_settings');
    }
};
