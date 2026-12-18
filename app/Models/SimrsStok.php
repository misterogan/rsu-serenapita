<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Saldo stok per ruangan dan obat/alkes, salinan lokal dari SIMRS. */
class SimrsStok extends Model
{
    protected $table = 'simrs_stok';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['stok' => 'float', 'pakai_30hari' => 'float', 'per_hari' => 'float', 'sisa_hari' => 'float', 'dipesan' => 'float', 'tersedia' => 'float',
            'min_stok' => 'float', 'maks_stok' => 'float', 'harga' => 'float', 'setting_ganda' => 'int',
            'is_highalert' => 'bool', 'is_narcotic' => 'bool', 'synced_at' => 'datetime'];
    }
}
