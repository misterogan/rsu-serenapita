<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Rekap harian per tindakan / obat-alkes (nilai dan qty), salinan lokal dari SIMRS. */
class SimrsItemHarian extends Model
{
    protected $table = 'simrs_item_harian';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'qty' => 'float', 'nilai' => 'float'];
    }
}
