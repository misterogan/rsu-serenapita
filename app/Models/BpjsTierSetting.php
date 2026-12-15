<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BpjsTierSetting extends Model
{
    protected $fillable = ['kelaspelayanan_id', 'kelas', 'waspada', 'batas'];
    protected $casts = ['kelaspelayanan_id' => 'int', 'waspada' => 'float', 'batas' => 'float'];
}
