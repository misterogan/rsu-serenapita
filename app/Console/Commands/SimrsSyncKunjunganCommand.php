<?php

namespace App\Console\Commands;

use App\Models\BpjsTierSetting;
use App\Models\Setting;
use App\Models\SimrsItemHarian;
use App\Models\SimrsKunjungan;
use App\Models\SimrsPembayaran;
use App\Models\SyncLog;
use App\Services\Bpjs\BpjsStatus;
use App\Services\Bpjs\SimrsKunjunganRepository;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Salin kunjungan, tagihan, item harian, dan pembayaran kasir dari SIMRS (hanya SELECT) ke tabel lokal
 * simrs_kunjungan, simrs_item_harian, dan simrs_pembayaran.
 * Biasa: jendela sejak awal bulan lalu + admisi yang belum pulang. --full: sejak 2026-11-01.
 * Bila gagal, data lokal tidak disentuh. Penghapusan hanya di dalam jendela sync.
 */
class SimrsSyncKunjunganCommand extends Command
{
    public const CACHE_KEY = 'simrs.kunjungan_synced_at';
    public const LOG_PREFIX = 'Kunjungan SIMRS: ';
    public const FULL_FROM = '2026-11-01';
    public const BED_SETTING = 'simrs_tempat_tidur';
    public const BATAL = [402, 628];

    protected $signature = 'simrs:sync-kunjungan {--full : Proses ulang semua data sejak 2026-11-01}';
    protected $description = 'Salin kunjungan dan tagihan pasien dari SIMRS ke tabel lokal Dasbor Pelayanan (hanya baca)';

    public function handle(SimrsKunjunganRepository $repo): int
    {
        if (! $repo->configured()) {
            $this->warn('Koneksi simrs_ro belum diatur (SIMRS_DB_HOST kosong). Tidak ada yang diperbarui.');

            return self::SUCCESS;
        }
        $now = Carbon::now();
        $from = $this->option('full') ? Carbon::parse(self::FULL_FROM) : $now->copy()->subMonthNoOverflow()->startOfMonth();
        $fromStr = $from->toDateTimeString();
        try {
            $rows = $this->build($repo->fetchKunjungan($fromStr), $now);
            $items = $repo->fetchItemHarian($fromStr);
            $bayar = $repo->fetchPembayaran($fromStr);
            $this->store($rows, $items, $bayar, $from, $now);
        } catch (Throwable $e) {
            $this->log(false, 'gagal, data lama dipertahankan. '.$e->getMessage());
            $this->error('Sinkron kunjungan gagal: '.mb_substr($e->getMessage(), 0, 300));

            return self::FAILURE;
        }
        $beds = $repo->tempatTidur();
        if ($beds !== null) {
            Setting::put(self::BED_SETTING, $beds);
        }
        Cache::forever(self::CACHE_KEY, $now->toIso8601String());
        $msg = count($rows).' pendaftaran, '.count($items).' item harian, dan '.count($bayar).' pembayaran kasir sejak '.$from->toDateString().' diperbarui';
        $this->log(true, $msg);
        $this->info($msg.'.');

        return self::SUCCESS;
    }

    /** @return array<int, array> baris simrs_kunjungan, kunci = pendaftaran_id */
    public function build(array $data, Carbon $now): array
    {
        $tiers = BpjsTierSetting::all()->keyBy('kelaspelayanan_id');
        $groups = [];
        foreach ($data['items'] as $it) {
            $k = $it['kelompok'] ?: 'Tanpa kelompok';
            $groups[$it['pendaftaran_id']][$k][$it['jenis']] = ($groups[$it['pendaftaran_id']][$k][$it['jenis']] ?? 0) + $it['jumlah'];
        }
        $cut = fn ($v, int $n) => $v !== null && $v !== '' ? mb_substr((string) $v, 0, $n) : null;
        $int = fn ($v) => $v !== null && $v !== '' ? (int) $v : null;

        $rows = [];
        foreach ($data['rows'] as $p) {
            $pid = (int) $p['pendaftaran_id'];
            $rincian = [];
            $tindakan = $obat = 0.0;
            foreach ($groups[$pid] ?? [] as $k => $v) {
                $t = (float) ($v['tindakan'] ?? 0);
                $o = (float) ($v['obat'] ?? 0);
                $tindakan += $t;
                $obat += $o;
                $rincian[] = ['kelompok' => $k, 'tindakan' => round($t, 2), 'obat' => round($o, 2), 'total' => round($t + $o, 2)];
            }
            usort($rincian, fn ($a, $b) => $b['total'] <=> $a['total']);
            $total = round($tindakan + $obat, 2);

            $admisiId = $int($p['pasienadmisi_id']);
            $admisi = $admisiId && $p['tgl_admisi'] ? Carbon::parse($p['tgl_admisi']) : null;
            $pulang = $admisiId && $p['tgl_pulang'] ? Carbon::parse($p['tgl_pulang']) : null;
            $kelasId = $admisiId ? $int($p['kelas_ranap_id']) : null;
            $hak = $admisiId ? $cut($p['hak_kelas'], 20) : null;
            $carabayar = $int($p['carabayar_id']);

            // Status tier hanya untuk rawat inap BPJS: estimasi INA-CBG dulu, lalu tier per kelas (sama dengan v1).
            $estimasi = $status = $persen = null;
            if ($admisiId && $carabayar === SimrsKunjungan::BPJS) {
                $estimasi = $data['estimasi'][$admisiId] ?? null;
                $tier = $kelasId !== null ? $tiers->get($kelasId) : null;
                $ev = BpjsStatus::evaluate($total, $estimasi, $tier?->waspada, $tier?->batas);
                [$status, $persen] = [$ev['status'], $ev['persen']];
            }

            $rows[$pid] = [
                'pendaftaran_id' => $pid,
                'pasien_hash' => self::pasienHash($p['pasien_id'] ?? null),
                'tgl_pendaftaran' => Carbon::parse($p['tgl_pendaftaran'])->toDateTimeString(),
                'instalasi_id' => $int($p['instalasi_id']),
                'instalasi_nama' => $cut($p['instalasi_nama'], 100),
                'ruangan_daftar_id' => $int($p['ruangan_daftar_id']),
                'ruangan_daftar_nama' => $cut($p['ruangan_daftar_nama'], 120),
                'carabayar_id' => $carabayar,
                'carabayar_nama' => $cut($p['carabayar_nama'], 100),
                'dokter_id' => $int($p['dokter_id']),
                'dokter_nama' => $cut($p['dokter_nama'], 150),
                'status_periksa' => $cut($p['status_periksa'], 20),
                'is_batal' => in_array($int($p['status_periksa']), self::BATAL, true),
                'pasienadmisi_id' => $admisiId,
                'tgl_admisi' => $admisi?->toDateTimeString(),
                'tgl_pulang' => $pulang?->toDateTimeString(),
                'ruangan_ranap_id' => $admisiId ? $int($p['ruangan_ranap_id']) : null,
                'ruangan_ranap_nama' => $admisiId ? $cut($p['ruangan_ranap_nama'], 120) : null,
                'kelas_ranap_id' => $kelasId,
                'kelas_ranap_nama' => $admisiId ? $cut($p['kelas_ranap_nama'], 100) : null,
                'dpjp_id' => $admisiId ? $int($p['dpjp_id']) : null,
                'dpjp_nama' => $admisiId ? $cut($p['dpjp_nama'], 150) : null,
                'lama_rawat_hari' => $admisi && $pulang ? max(1, (int) $admisi->copy()->startOfDay()->diffInDays($pulang->copy()->startOfDay())) : null,
                'carakeluar_nama' => $cut($data['pulang'][$pid]['carakeluar_nama'] ?? null, 100),
                'is_meninggal' => (bool) ($data['pulang'][$pid]['is_meninggal'] ?? false),
                'hak_kelas' => $hak,
                'naik_kelas' => $kelasId !== null && in_array($kelasId, [1, 2, 3], true) && is_numeric($hak) && $kelasId < (int) $hak,
                'ada_sep' => isset($data['sep'][$pid]),
                'diag_kode' => $cut($data['diag'][$pid]['kode'] ?? null, 20),
                'diag_nama' => $cut($data['diag'][$pid]['nama'] ?? null, 255),
                'diag_sumber' => $data['diag'][$pid]['sumber'] ?? null,
                'total_tindakan' => round($tindakan, 2),
                'total_obat' => round($obat, 2),
                'total' => $total,
                'rincian' => json_encode($rincian),
                'estimasi' => $estimasi,
                'status_tier' => $status,
                'persen_batas' => $persen,
                'synced_at' => $now->toDateTimeString(),
            ];
        }

        return $rows;
    }

    /** Penanda anonim untuk menghitung pasien unik; pasien_id, no RM, dan nama tidak disimpan. */
    public static function pasienHash(mixed $pasienId): ?string
    {
        return $pasienId !== null && $pasienId !== '' ? hash('sha256', $pasienId.config('app.key')) : null;
    }

    /**
     * Satu transaksi: upsert kunjungan, hapus yang hilang di dalam jendela saja, ganti item harian di dalam jendela.
     * Pembayaran: sama dengan kunjungan, jadi yang dibatalkan (is_deleted) di SIMRS ikut terhapus.
     */
    protected function store(array $rows, array $items, array $bayar, Carbon $from, Carbon $now): void
    {
        DB::transaction(function () use ($rows, $items, $bayar, $from, $now) {
            $update = $rows ? array_values(array_diff(array_keys(reset($rows)), ['pendaftaran_id'])) : [];
            foreach (array_chunk(array_values($rows), 200) as $chunk) {
                SimrsKunjungan::upsert($chunk, ['pendaftaran_id'], $update);
            }
            $ids = array_keys($rows);
            SimrsKunjungan::where('tgl_pendaftaran', '>=', $from->toDateTimeString())
                ->when($ids, fn ($q) => $q->whereNotIn('pendaftaran_id', $ids))
                ->delete();

            SimrsItemHarian::where('tanggal', '>=', $from->toDateString())->delete();
            foreach (array_chunk($items, 500) as $chunk) {
                SimrsItemHarian::insert($chunk);
            }

            $bayar = array_map(fn ($b) => $b + ['synced_at' => $now->toDateTimeString()], $bayar);
            foreach (array_chunk($bayar, 500) as $chunk) {
                SimrsPembayaran::upsert($chunk, ['pembayaranpelayanan_id']);
            }
            $ids = array_column($bayar, 'pembayaranpelayanan_id');
            SimrsPembayaran::where('tgl_pembayaran', '>=', $from->toDateTimeString())
                ->when($ids, fn ($q) => $q->whereNotIn('pembayaranpelayanan_id', $ids))
                ->delete();
        });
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
