<?php

namespace App\Console\Commands;

use App\Models\BpjsSnapshot;
use App\Models\BpjsSnapshotHourly;
use App\Models\BpjsTierSetting;
use App\Models\SyncLog;
use App\Services\Bpjs\BpjsStatus;
use App\Services\Bpjs\SimrsBpjsRepository;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Hitung tagihan berjalan pasien BPJS rawat inap dari SIMRS (hanya SELECT) lalu simpan ke snapshot aplikasi.
 * Bila gagal, snapshot lama tidak disentuh. Riwayat per jam disimpan 90 hari.
 */
class BpjsSyncCommand extends Command
{
    public const CACHE_KEY = 'bpjs.synced_at';
    public const LOG_PREFIX = 'BPJS: ';

    protected $signature = 'bpjs:sync';
    protected $description = 'Perbarui snapshot tagihan pasien BPJS rawat inap dari SIMRS (hanya baca)';

    public function handle(SimrsBpjsRepository $repo): int
    {
        if (! $repo->configured()) {
            $this->warn('Koneksi simrs_ro belum diatur (SIMRS_DB_HOST kosong). Tidak ada yang diperbarui.');

            return self::SUCCESS;
        }
        $now = Carbon::now();
        try {
            $rows = $this->build($repo->fetch(), $now);
            $this->store($rows, $now);
        } catch (Throwable $e) {
            $this->log(false, 'gagal, snapshot lama dipertahankan. '.$e->getMessage());
            $this->error('Sinkron BPJS gagal: '.mb_substr($e->getMessage(), 0, 300));

            return self::FAILURE;
        }
        Cache::forever(self::CACHE_KEY, $now->toIso8601String());
        $this->log(true, count($rows).' pasien rawat inap diperbarui');
        $this->info(count($rows).' pasien BPJS rawat inap diperbarui.');

        return self::SUCCESS;
    }

    /** @return array<int, array> baris snapshot, kunci = pendaftaran_id */
    public function build(array $data, Carbon $now): array
    {
        $tiers = BpjsTierSetting::all()->keyBy('kelaspelayanan_id');
        $groups = [];
        foreach ($data['items'] as $it) {
            $k = $it['kelompok'] ?: 'Tanpa kelompok';
            $groups[$it['pendaftaran_id']][$k][$it['jenis']] = ($groups[$it['pendaftaran_id']][$k][$it['jenis']] ?? 0) + $it['jumlah'];
        }

        $rows = [];
        foreach ($data['patients'] as $p) {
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

            $kelasId = $p['kelaspelayanan_id'] !== null ? (int) $p['kelaspelayanan_id'] : null;
            $tier = $kelasId !== null ? $tiers->get($kelasId) : null;
            $estimasi = $data['estimasi'][(int) $p['pasienadmisi_id']] ?? null;
            $ev = BpjsStatus::evaluate($total, $estimasi, $tier?->waspada, $tier?->batas);
            [$waspada, $batas] = match ($ev['pembanding']) {
                'inacbg' => [round($estimasi * BpjsStatus::INACBG_KUNING / 100, 2), $estimasi],
                'tier' => [$tier->waspada, $tier->batas],
                default => [null, null],
            };
            $admisi = $p['tgl_admisi'] ? Carbon::parse($p['tgl_admisi']) : null;
            $lama = BpjsStatus::lamaRawat($admisi, $now);

            $rows[$pid] = [
                'pendaftaran_id' => $pid,
                'pasienadmisi_id' => (int) $p['pasienadmisi_id'],
                'no_rm' => $p['no_rekam_medik'] !== null ? mb_substr((string) $p['no_rekam_medik'], 0, 30) : null,
                'inisial' => mb_substr(BpjsStatus::initials($p['nama_pasien']), 0, 12),
                'ruangan' => $p['ruangan_nama'] !== null ? mb_substr($p['ruangan_nama'], 0, 120) : null,
                'kelaspelayanan_id' => $kelasId,
                'kelas' => $p['kelaspelayanan_nama'] !== null ? mb_substr($p['kelaspelayanan_nama'], 0, 100) : null,
                'hak_kelas' => $p['klsrawat'] !== null ? mb_substr((string) $p['klsrawat'], 0, 20) : null,
                'dpjp' => $p['nama_pegawai'] !== null ? mb_substr($p['nama_pegawai'], 0, 150) : null,
                'tgl_admisi' => $admisi?->toDateTimeString(),
                'lama_rawat' => $lama,
                'tagihan_tindakan' => round($tindakan, 2),
                'tagihan_obat' => round($obat, 2),
                'total' => $total,
                'pembanding' => $ev['pembanding'],
                'estimasi' => $estimasi,
                'waspada' => $waspada,
                'batas' => $batas,
                'persen' => $ev['persen'],
                'status' => $ev['status'],
                'perlu_cek' => BpjsStatus::perluCek($lama),
                'rincian' => json_encode($rincian),
                'synced_at' => $now->toDateTimeString(),
            ];
        }

        return $rows;
    }

    /** Simpan dalam satu transaksi: upsert snapshot aktif, hapus snapshot pasien pulang, catat riwayat jam ini, bersihkan riwayat > 90 hari. */
    protected function store(array $rows, Carbon $now): void
    {
        DB::transaction(function () use ($rows, $now) {
            $update = $rows ? array_values(array_diff(array_keys(reset($rows)), ['pendaftaran_id'])) : [];
            foreach (array_chunk(array_values($rows), 200) as $chunk) {
                BpjsSnapshot::upsert($chunk, ['pendaftaran_id'], $update);
            }
            BpjsSnapshot::whereNotIn('pendaftaran_id', array_keys($rows))->delete();

            $jam = $now->copy()->startOfHour()->toDateTimeString();
            $hourly = array_map(fn ($r) => ['pendaftaran_id' => $r['pendaftaran_id'], 'jam' => $jam, 'total' => $r['total']], array_values($rows));
            foreach (array_chunk($hourly, 500) as $chunk) {
                BpjsSnapshotHourly::upsert($chunk, ['pendaftaran_id', 'jam'], ['total']);
            }
            BpjsSnapshotHourly::where('jam', '<', $now->copy()->subDays(BpjsSnapshotHourly::KEEP_DAYS))->delete();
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
