<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Ringkasan stok per hari dan ruangan (ruangan_id 0 = semua), untuk grafik tren tab Stok Obat. */
class StokSnapshotHarian extends Model
{
    protected $table = 'stok_snapshot_harian';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'nilai_persediaan' => 'float', 'nilai_kedaluwarsa' => 'float', 'nilai_ed_90' => 'float',
            'nilai_tidak_bergerak' => 'float', 'hari_persediaan' => 'float'];
    }
}
