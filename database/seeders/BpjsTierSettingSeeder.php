<?php

namespace Database\Seeders;

use App\Models\BpjsTierSetting;
use Illuminate\Database\Seeder;

/** Nilai awal tier biaya per kelas (brief Dasbor BPJS). Jalankan manual: php artisan db:seed --class=BpjsTierSettingSeeder */
class BpjsTierSettingSeeder extends Seeder
{
    public const TIERS = [
        1 => ['KELAS 1', 5473528, 9560621],
        2 => ['KELAS 2', 7182570, 9428091],
        3 => ['KELAS 3', 6252563, 7685055],
        5 => ['KELAS UTAMA (NICU)', 9346635, 10264466],
        4 => ['VIP (ICU/PICU)', null, null],
        6 => ['GENERAL', null, null],
    ];

    public function run(): void
    {
        foreach (self::TIERS as $id => [$kelas, $waspada, $batas]) {
            // Hanya membuat yang belum ada, supaya nilai yang sudah diubah admin tidak tertimpa.
            BpjsTierSetting::firstOrCreate(['kelaspelayanan_id' => $id], ['kelas' => $kelas, 'waspada' => $waspada, 'batas' => $batas]);
        }
    }
}
