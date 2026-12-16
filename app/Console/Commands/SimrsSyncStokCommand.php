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

/** Salin saldo stok dan batch dari SIMRS (hanya SELECT) ke tabel lokal. Isi diganti penuh; bila gagal, data lama dipertahankan. */
class SimrsSyncStokCommand extends Command
{
    public const LOG_PREFIX = 'Stok SIMRS: ';

    protected $signature = 'simrs:sync-stok';
    protected $description = 'Salin saldo stok obat/alkes dari SIMRS ke tabel lokal tab Stok Obat (hanya baca)';

    public function handle(SimrsStokRepository $repo): int
    {
        if (! $repo->configured()) {
            $this->warn('Koneksi simrs_ro belum diatur (SIMRS_DB_HOST kosong). Tidak ada yang diperbarui.');

            return self::SUCCESS;
        }
        $now = Carbon::now();
        try {
            $data = $repo->fetchStok($now->copy()->subDays((int) config('serenapita.stok.pemakaian_hari')));
            $stok = $this->buildStok($data['stok'], $now);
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
        $msg = count($stok).' saldo stok dan '.count($batch).' batch diperbarui';
        $this->log(true, $msg);
        $this->info($msg.'.');

        return self::SUCCESS;
    }

    protected function buildStok(array $data, Carbon $now): array
    {
        $rows = [];
        foreach ($data as $s) {
            $stok = round((float) $s['stok'], 2);
            $pakai = round((float) $s['pakai'], 2);
            $ev = StokStatus::evaluate($stok, $pakai);
            if ($ev['status'] === null) {
                continue; // stok kosong dan tidak dipakai: bukan obat yang perlu dipantau
            }
            $rows[] = [
                'ruangan_id' => (int) $s['ruangan_id'],
                'ruangan_nama' => $this->cut($s['ruangan_nama'], 120),
                'obatalkes_id' => (int) $s['obatalkes_id'],
                'kode' => $this->cut($s['obatalkes_kode'], 60),
                'nama' => $this->cut($s['obatalkes_nama'], 255),
                'jenis' => $this->cut($s['jenisobatalkes_nama'], 120),
                'satuan' => $this->cut($s['satuanunit_nama'], 60),
                'stok' => $stok,
                'pakai_30hari' => $pakai,
                'per_hari' => round($ev['per_hari'], 4),
                'sisa_hari' => $ev['sisa_hari'] === null ? null : round($ev['sisa_hari'], 2),
                'status' => $ev['status'],
                'minimalstok' => (float) $s['minimalstok'] > 0 ? (float) $s['minimalstok'] : null,
                'is_highalert' => (bool) $s['is_highalert'],
                'is_narcotic' => (bool) $s['is_narcotic'],
                'synced_at' => $now->toDateTimeString(),
            ];
        }

        return $rows;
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

    protected function cut(mixed $v, int $n): ?string
    {
        $v = trim((string) $v);

        return $v !== '' ? mb_substr($v, 0, $n) : null;
    }

    /** Gagal selalu dicatat; berhasil cukup sekali per jam agar log Integrasi SIMRS tidak penuh. */
    protected function log(bool $ok, string $message): void
    {
        if ($ok) {
            $last = SyncLog::where('message', 'like', self::LOG_PREFIX.'%')->latest('id')->first();
            if ($last && $last->ok && $last->created_at?->gt(Carbon::now()->subHour())) {
                return;
            }
        }
        SyncLog::create(['ok' => $ok, 'message' => mb_substr(self::LOG_PREFIX.$message, 0, 250)]);
    }
}
