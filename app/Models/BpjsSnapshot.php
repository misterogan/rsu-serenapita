<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BpjsSnapshot extends Model
{
    public const STATUSES = ['merah' => 'Merah', 'kuning' => 'Kuning', 'hijau' => 'Hijau', 'abu' => 'Abu-abu'];
    public const BADGES = ['merah' => 'b-red', 'kuning' => 'b-amber', 'hijau' => 'b-green', 'abu' => 'b-grey'];

    public $timestamps = false;
    protected $guarded = ['id'];
    protected $casts = [
        'tgl_admisi' => 'datetime', 'synced_at' => 'datetime', 'rincian' => 'array', 'perlu_cek' => 'bool',
        'total' => 'float', 'tagihan_tindakan' => 'float', 'tagihan_obat' => 'float',
        'estimasi' => 'float', 'waspada' => 'float', 'batas' => 'float', 'persen' => 'float',
    ];

    public function hourly(): HasMany
    {
        return $this->hasMany(BpjsSnapshotHourly::class, 'pendaftaran_id', 'pendaftaran_id')->orderBy('jam');
    }
}
