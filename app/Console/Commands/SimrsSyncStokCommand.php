<?php

namespace App\Console\Commands;

use App\Models\SimrsStok;
use App\Models\SimrsStokBatch;
use App\Models\SyncLog;
use App\Services\Bpjs\SimrsStokRepository;
use App\Services\Bpjs\StokStatus;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/** Salin stok (view infostokobatalkes_v, sama dengan layar Informasi Stok SIMRS), pemakaian, dan batch dari SIMRS (hanya SELECT) ke tabel lokal. Isi diganti penuh; bila gagal, data lama dipertahankan. */
class SimrsSyncStokCommand extends Command
{
    public const LOG_PREFIX = 'Stok SIMRS: ';

    protected $signature = 'simrs:sync-stok';
    protected $description = 'Salin saldo stok obat/alkes dari SIMRS ke tabel lokal tab Stok Obat (hanya baca)';

    /** Jumlah baris ganda view (ruangan × obat sama) yang dilewati pada sync terakhir. */
    protected int $ganda = 0;

    public function handle(SimrsStokRepository $repo): int
    {
        if (! $repo->configured()) {
            $this->warn('Koneksi simrs_ro belum diatur (SIMRS_DB_HOST kosong). Tidak ada yang diperbarui.');

            return self::SUCCESS;
        }
        $now = Carbon::now();
        $this->ganda = 0;
        try {
            $data = $repo->fetchStok($now->copy()->subDays((int) config('serenapita.stok.pemakaian_hari')));
            $dibaca = count($data['stok']);
            $stok = $this->buildStok($data['stok'], $data['pakai'], $now);
            if (! $stok) {
                throw new RuntimeException('SIMRS tidak mengembalikan data stok (0 baris).');
            }
            $batch = $this->buildBatch($data['batch'], $now);
            DB::transaction(function () use ($stok, $batch) {
                SimrsStok::query()->delete();
                SimrsStokBatch::query()->delete();
                foreach (array_chunk($stok, 500) as $chunk) {
                    SimrsStok::insert($chunk);
                }
                foreach (array_chunk($batch, 500) as $chunk) {
                    SimrsStokBatch::insert($chunk);
                }
            });
        } catch (Throwable $e) {
            $this->log(false, 'gagal, data lama dipertahankan. '.$e->getMessage());
            $this->error('Sinkron stok gagal: '.mb_substr($e->getMessage(), 0, 300));

            return self::FAILURE;
        }
        $msg = $dibaca.' baris view dibaca, '.count($stok).' saldo stok dan '.count($batch).' batch diperbarui'
            .($this->ganda ? '; '.$this->ganda.' baris ganda view (setting min/maks konfigrak_m dobel) dilewati' : '');
        $this->log(true, $msg, $this->ganda > 0);
        $this->info($msg.'.');

        return self::SUCCESS;
    }

    /**
     * Satu baris per ruangan × obat; angka stok tidak diubah. Baris ganda di view hanya berasal dari join konfigrak_m (setting min/maks dobel),
     * sehingga qty di semua baris sama: JANGAN dijumlahkan. Qty dari baris pertama, min/maks memakai nilai terbesar.
     */
    protected function buildStok(array $data, array $pakaiRows, Carbon $now): array
    {
        $pakai = [];
        foreach ($pakaiRows as $p) {
            $pakai[(int) $p['ruangan_id'].'-'.(int) $p['obatalkes_id']] = (float) $p['pakai'];
        }
        $rows = [];
        foreach ($data as $s) {
            $key = (int) $s['ruangan_id'].'-'.(int) $s['obatalkes_id'];
            $min = (float) $s['min_stok'] > 0 ? (float) $s['min_stok'] : null;
            $maks = (float) $s['max_stok'] > 0 ? (float) $s['max_stok'] : null;
            if (isset($rows[$key])) {
                $this->ganda++;
                $rows[$key]['setting_ganda']++;
                $rows[$key]['min_stok'] = $this->larger($rows[$key]['min_stok'], $min);
                $rows[$key]['maks_stok'] = $this->larger($rows[$key]['maks_stok'], $maks);
                continue;
            }
            $rows[$key] = [
                'stok' => round((float) $s['qty_stok'], 2),
                'dipesan' => round((float) $s['qty_dipesan'], 2),
                'tersedia' => round((float) $s['qty_tersedia'], 2),
                'ruangan_id' => (int) $s['ruangan_id'],
                'ruangan_nama' => $this->cut($s['ruangan_nama'], 120),
                'obatalkes_id' => (int) $s['obatalkes_id'],
                'kode' => $this->cut($s['obatalkes_kode'], 60),
                'nama' => $this->cut($s['obatalkes_nama'], 255),
                'jenis' => $this->cut($s['jenisobatalkes_nama'], 120),
                'satuan' => $this->cut($s['satuankecil_nama'], 60),
                'min_stok' => $min,
                'maks_stok' => $maks,
                'harga' => $s['harganetto_ygdipakai'] === null ? null : round((float) $s['harganetto_ygdipakai'], 2),
                'ven' => $this->cut($s['ven'], 60),
                'setting_ganda' => 0,
                'is_highalert' => (bool) $s['is_highalert'],
                'is_narcotic' => (bool) $s['is_narcotic'],
                'pakai_30hari' => round($pakai[$key] ?? 0.0, 2),
                'synced_at' => $now->toDateTimeString(),
            ];
        }
        foreach ($rows as &$r) {
            $ev = StokStatus::evaluate($r['tersedia'], $r['pakai_30hari'], (float) $r['min_stok']);
            $r['per_hari'] = round($ev['per_hari'], 4);
            $r['sisa_hari'] = $ev['sisa_hari'] === null ? null : round($ev['sisa_hari'], 2);
            $r['status'] = $ev['status'];
        }
        unset($r);

        return array_values($rows);
    }

    protected function buildBatch(array $data, Carbon $now): array
    {
        $rows = [];
        foreach ($data as $b) {
            $tgl = substr((string) $b['tglkadaluarsa'], 0, 10);
            $sisa = round((float) $b['sisa'], 2);
            // Salah ketik tahun di SIMRS (mis. 0202 atau 20270) tidak boleh menggagalkan seluruh sync.
            if ($sisa <= 0 || ! preg_match('/^[1-9]\d{3}-\d{2}-\d{2}$/', $tgl)) {
                continue;
            }
            $rows[] = [
                'ruangan_id' => (int) $b['ruangan_id'],
                'obatalkes_id' => (int) $b['obatalkes_id'],
                'nama' => $this->cut($b['obatalkes_nama'], 255),
                'nobatch' => $this->cut($b['nobatch'], 100),
                'tglkadaluarsa' => $tgl,
                'sisa' => $sisa,
                'synced_at' => $now->toDateTimeString(),
            ];
        }

        return $rows;
    }

    protected function larger(?float $a, ?float $b): ?float
    {
        return $a === null ? $b : ($b === null ? $a : max($a, $b));
    }

    protected function cut(mixed $v, int $n): ?string
    {
        $v = trim((string) $v);

        return $v !== '' ? mb_substr($v, 0, $n) : null;
    }

    /** Gagal (atau ada yang perlu diperhatikan) selalu dicatat; berhasil biasa cukup sekali per jam agar log Integrasi SIMRS tidak penuh. */
    protected function log(bool $ok, string $message, bool $always = false): void
    {
        if ($ok && ! $always) {
            $last = SyncLog::where('message', 'like', self::LOG_PREFIX.'%')->latest('id')->first();
            if ($last && $last->ok && $last->created_at?->gt(Carbon::now()->subHour())) {
                return;
            }
        }
        SyncLog::create(['ok' => $ok, 'message' => mb_substr(self::LOG_PREFIX.$message, 0, 250)]);
    }
}
