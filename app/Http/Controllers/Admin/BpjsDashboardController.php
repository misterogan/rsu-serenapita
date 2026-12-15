<?php

namespace App\Http\Controllers\Admin;

use App\Console\Commands\BpjsSyncCommand;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\BpjsSnapshot;
use App\Models\SyncLog;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/** Dasbor BPJS: hanya membaca snapshot di database aplikasi (diisi bpjs:sync), tidak pernah query ke SIMRS. */
class BpjsDashboardController extends Controller
{
    public const STALE_MINUTES = 15;

    public function index(Request $request)
    {
        return view('admin.bpjs.index', $this->monitorData($request));
    }

    /** Data monitoring tier (dipakai halaman ini dan tab "Monitoring Tier" di Dasbor Pelayanan). */
    public function monitorData(Request $request): array
    {
        $all = BpjsSnapshot::query()->get();
        $f = [
            'ruangan' => (string) $request->query('ruangan', ''),
            'kelas' => (string) $request->query('kelas', ''),
            'status' => array_key_exists((string) $request->query('status'), BpjsSnapshot::STATUSES) ? (string) $request->query('status') : '',
        ];
        $rows = $all
            ->when($f['ruangan'] !== '', fn ($c) => $c->where('ruangan', $f['ruangan']))
            ->when($f['kelas'] !== '', fn ($c) => $c->where('kelas', $f['kelas']))
            ->when($f['status'] !== '', fn ($c) => $c->where('status', $f['status']))
            ->sortByDesc(fn ($s) => $s->persen ?? -1)->values();

        $wards = $all->groupBy(fn ($s) => $s->ruangan ?? '-')->map(fn ($g, $name) => [
            'ruangan' => $name, 'jumlah' => $g->count(), 'total' => $g->sum('total'),
        ] + array_map(fn ($st) => $g->where('status', $st)->count(), array_combine(array_keys(BpjsSnapshot::STATUSES), array_keys(BpjsSnapshot::STATUSES))))
            ->sortKeys()->values();

        return [
            'rows' => $rows, 'wards' => $wards, 'f' => $f,
            'counts' => $all->countBy('status'), 'jumlah' => $all->count(),
            'ruangans' => $all->pluck('ruangan')->filter()->unique()->sort()->values(),
            'kelases' => $all->pluck('kelas')->filter()->unique()->sort()->values(),
            'usesTier' => $all->contains('pembanding', 'tier'),
            'isAdmin' => BpjsTierController::isAdmin($request->user()),
        ] + $this->freshness($all->max('synced_at'));
    }

    /** Detail satu pasien: rincian per kelompok INA-CBG dan grafik kenaikan tagihan per jam. */
    public function show(Request $request, int $pendaftaran)
    {
        $s = BpjsSnapshot::where('pendaftaran_id', $pendaftaran)->firstOrFail();
        ActivityLog::record('Membuka detail pasien BPJS RM '.$s->no_rm);

        return view('admin.bpjs.show', ['s' => $s, 'hourly' => $s->hourly()->get()] + $this->freshness($s->synced_at));
    }

    /** Waktu data terakhir dan peringatan bila sinkron terakhir lebih tua dari 15 menit. */
    protected function freshness(?Carbon $fallback): array
    {
        $cached = Cache::get(BpjsSyncCommand::CACHE_KEY);
        $syncedAt = $cached ? Carbon::parse($cached) : $fallback;
        $last = SyncLog::where('message', 'like', BpjsSyncCommand::LOG_PREFIX.'%')->latest('id')->first();

        return [
            'syncedAt' => $syncedAt,
            'stale' => ! $syncedAt || $syncedAt->lt(Carbon::now()->subMinutes(self::STALE_MINUTES)),
            'lastError' => $last && ! $last->ok ? $last : null,
        ];
    }
}
