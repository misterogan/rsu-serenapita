<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Ringkasan stok harian per ruangan (ruangan_id 0 = semua ruangan), diisi stok:snapshot dari tabel lokal. */
    public function up(): void
    {
        Schema::create('stok_snapshot_harian', function (Blueprint $t) {
            $t->id();
            $t->date('tanggal');
            $t->unsignedInteger('ruangan_id');
            $t->decimal('nilai_persediaan', 18, 2)->default(0);
            $t->decimal('nilai_kedaluwarsa', 18, 2)->default(0);
            $t->decimal('nilai_ed_90', 18, 2)->default(0);
            $t->decimal('nilai_tidak_bergerak', 18, 2)->default(0);
            $t->unsignedInteger('jumlah_habis')->default(0);
            $t->unsignedInteger('jumlah_vital_habis')->default(0);
            $t->unsignedInteger('jumlah_di_bawah_minimal')->default(0);
            $t->decimal('hari_persediaan', 10, 1)->nullable();
            $t->timestamps();
            $t->unique(['tanggal', 'ruangan_id'], 'stok_snapshot_unik');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stok_snapshot_harian');
    }
};
