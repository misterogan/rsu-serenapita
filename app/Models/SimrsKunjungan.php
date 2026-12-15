<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Satu pendaftaran SIMRS (tanpa identitas pasien), salinan lokal untuk Dasbor Pelayanan. */
class SimrsKunjungan extends Model
{
    public const BPJS = 6;
    public const UMUM = 5;
    public const RJ = 1;
    public const IGD = 2;
    public const RI = 3;

    protected $table = 'simrs_kunjungan';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'tgl_pendaftaran' => 'datetime', 'tgl_admisi' => 'datetime', 'tgl_pulang' => 'datetime', 'synced_at' => 'datetime',
            'is_batal' => 'boolean', 'is_meninggal' => 'boolean', 'naik_kelas' => 'boolean', 'ada_sep' => 'boolean',
            'total_tindakan' => 'float', 'total_obat' => 'float', 'total' => 'float', 'estimasi' => 'float', 'persen_batas' => 'float',
            'rincian' => 'array',
        ];
    }
}
