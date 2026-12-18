<?php

namespace App\Console\Commands;

use App\Models\SimrsStok;
use App\Models\StokSnapshotHarian;
use App\Services\Bpjs\StokReport;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/** Ringkasan stok hari ini per ruangan + 0 (semua) ke stok_snapshot_harian. Hanya tabel lokal; aman dijalankan ulang (upsert). */
class StokSnapshotCommand extends Command
{
    protected $signature = 'stok:snapshot';

    protected $description = 'Simpan ringkasan stok harian (nilai persediaan, kedaluwarsa, Vital habis, dst.) dari data lokal';

    public function handle(): int
    {
        if (! SimrsStok::exists()) {
            $this->warn('simrs_stok kosong; snapshot tidak dibuat.');

            return self::SUCCESS;
        }
        $tanggal = Carbon::today()->toDateString();
        $ids = SimrsStok::query()->distinct()->pluck('ruangan_id')->map(fn ($id) => (int) $id)->push(0)->unique();
        $rows = $ids->map(fn (int $id) => ['tanggal' => $tanggal, 'ruangan_id' => $id] + StokReport::forRoom($id)->snapshot())->values()->all();
        StokSnapshotHarian::upsert($rows, ['tanggal', 'ruangan_id'], array_keys(array_diff_key($rows[0], ['tanggal' => 1, 'ruangan_id' => 1])));
        $this->info('Snapshot stok '.$tanggal.': '.count($rows).' baris (termasuk 0 = semua ruangan).');

        return self::SUCCESS;
    }
}
