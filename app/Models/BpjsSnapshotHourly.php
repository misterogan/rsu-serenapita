<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BpjsSnapshotHourly extends Model
{
    public const KEEP_DAYS = 90;

    public $timestamps = false;
    protected $table = 'bpjs_snapshot_hourly';
    protected $fillable = ['pendaftaran_id', 'jam', 'total'];
    protected $casts = ['jam' => 'datetime', 'total' => 'float'];
}
