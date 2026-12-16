<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sisa stok per batch dan tanggal kedaluwarsa, salinan lokal dari SIMRS. */
class SimrsStokBatch extends Model
{
    protected $table = 'simrs_stok_batch';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tglkadaluarsa' => 'date', 'sisa' => 'float', 'synced_at' => 'datetime'];
    }
}
