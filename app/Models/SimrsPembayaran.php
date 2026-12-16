<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Satu pembayaran kasir SIMRS yang tidak batal (tanpa identitas pasien), salinan lokal untuk Dasbor Pelayanan. */
class SimrsPembayaran extends Model
{
    protected $table = 'simrs_pembayaran';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'tgl_pembayaran' => 'datetime', 'synced_at' => 'datetime',
            'total_biayatindakan' => 'float', 'total_biayaoa' => 'float', 'total_discount' => 'float', 'total_subsidiasuransi' => 'float',
        ];
    }
}
