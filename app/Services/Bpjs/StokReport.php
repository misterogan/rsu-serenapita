<?php

namespace App\Services\Bpjs;

use App\Console\Commands\SimrsSyncStokCommand;
use App\Models\SimrsStok;
use App\Models\SimrsStokBatch;
use App\Models\SyncLog;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Data tab Stok Obat. Hanya membaca simrs_stok dan simrs_stok_batch (tabel lokal), tidak pernah ke SIMRS. */
class StokReport
{
    public const RUANGAN = ['central' => 'Farmasi Central', 'gudang' => 'Gudang Farmasi', 'semua' => 'Semua'];
    public const KELOMPOK = ['lewat' => 'Sudah kedaluwarsa', 'lt30' => '< 30 hari', 'lt90' => '30–90 hari'];
    public const STALE_MINUTES = 30;
    public const SYNC_EVERY_MINUTES = 15;
    public const MAX_ROWS = 200;

    protected ?Collection $all = null;

    /** @param array{ruangan: string, jenis: ?string, status: ?string, cari: string, alert: bool} $f */
    public function __construct(public readonly array $f)
    {
    }

    public static function fromRequest(Request $r): self
    {
        $str = fn (string $k) => is_string($r->query($k)) ? trim($r->query($k)) : '';

        return new self([
            'ruangan' => isset(self::RUANGAN[$str('ruangan')]) ? $str('ruangan') : 'central',
            'jenis' => $str('jenis') !== '' ? $str('jenis') : null,
            'status' => isset(StokStatus::LABELS[$str('status')]) ? $str('status') : null,
            'cari' => mb_substr($str('cari'), 0, 100),
            'alert' => $r->boolean('alert'),
        ]);
    }

    /** Parameter filter aktif, untuk tautan CSV. */
    public function query(): array
    {
        return array_filter(['alert' => $this->f['alert'] ? 1 : null] + $this->f, fn ($v) => $v !== null && $v !== '');
    }

    public function data(): array
    {
        $rows = $this->rows();
        $sum = fn (string $k) => round(array_sum(array_column($rows, $k)), 2);
        $batches = $this->batches();
        $count = $this->inRoom($this->matched())->countBy('status');
        $group = collect($batches)->countBy('kelompok_id');

        return [
            'f' => $this->f,
            'jenisOptions' => $this->all()->pluck('jenis')->filter()->unique()->sort()->values()->all(),
            'kpi' => [
                'habis' => $count[StokStatus::HABIS] ?? 0, 'minimal' => $count[StokStatus::MINIMAL] ?? 0, 'kritis' => $count[StokStatus::KRITIS] ?? 0, 'waspada' => $count[StokStatus::WASPADA] ?? 0,
                'lewat' => $group['lewat'] ?? 0, 'lt30' => $group['lt30'] ?? 0,
            ],
            'charts' => ['status' => $this->statusChart(), 'pakai' => $this->usageChart()],
            'rows' => array_slice($rows, 0, self::MAX_ROWS), 'total' => count($rows),
            // Seperti baris total layar Informasi Stok SIMRS: dijumlahkan apa adanya walau satuan berbeda.
            'totals' => ['stok' => $sum('stok'), 'dipesan' => $sum('dipesan'), 'tersedia' => $sum('tersedia'), 'nilai' => $sum('nilai')],
            'batches' => array_slice($batches, 0, self::MAX_ROWS), 'batchTotal' => count($batches),
        ] + self::freshness();
    }

    /** Tabel utama: menurut prioritas status, lalu sisa hari terkecil. Stok Gudang/Central yang dipakai = tersedia (bukan stok total). */
    public function rows(): array
    {
        $stok = $this->all()->groupBy('obatalkes_id')->map(fn ($g) => $g->pluck('tersedia', 'ruangan_id'));
        $prio = array_flip(array_keys(StokStatus::LABELS));
        $gudangId = (int) config('serenapita.stok.ruangan_gudang');
        $centralId = (int) config('serenapita.stok.ruangan_central');

        return $this->inRoom($this->matched())
            ->when($this->f['status'], fn ($c, $s) => $c->where('status', $s))
            ->sort(fn ($a, $b) => [$prio[$a['status']] ?? 99, $a['sisa_hari'] ?? INF, -$a['per_hari'], $a['nama']]
                <=> [$prio[$b['status']] ?? 99, $b['sisa_hari'] ?? INF, -$b['per_hari'], $b['nama']])
            ->map(function (array $s) use ($stok, $gudangId, $centralId) {
                $gudang = $stok[$s['obatalkes_id']][$gudangId] ?? 0.0;
                $central = $stok[$s['obatalkes_id']][$centralId] ?? 0.0;

                $min = (float) $s['min_stok'];

                return $s + [
                    'status_label' => StokStatus::LABELS[$s['status']] ?? $s['status'],
                    'nilai' => $s['harga'] === null ? null : round($s['stok'] * $s['harga'], 2),
                    'stok_gudang' => $gudang,
                    'tindakan' => StokStatus::tindakan((int) $s['ruangan_id'], $s['status'], $s['per_hari'], $gudang, max(0.0, $min - $s['tersedia'])),
                    'saran' => StokStatus::saran($s['per_hari'], $central + $gudang, $min),
                ];
            })->values()->all();
    }

    /** Batch lewat atau mendekati kedaluwarsa (sampai 90 hari). Filter status tidak berlaku di sini. */
    public function batches(): array
    {
        $today = Carbon::today();
        $info = $this->all()->keyBy('obatalkes_id');
        $rooms = $this->all()->pluck('ruangan_nama', 'ruangan_id');
        $rows = SimrsStokBatch::whereDate('tglkadaluarsa', '<=', $today->copy()->addDays(90)->toDateString())
            ->orderBy('tglkadaluarsa')->orderBy('nama')->get()->toBase()
            ->map(function (SimrsStokBatch $b) use ($today, $info, $rooms) {
                $o = $info[$b->obatalkes_id] ?? [];
                $hari = (int) $today->diffInDays($b->tglkadaluarsa, false);
                $id = $hari < 0 ? 'lewat' : ($hari < 30 ? 'lt30' : 'lt90');

                return [
                    'ruangan_id' => (int) $b->ruangan_id, 'ruangan_nama' => $rooms[$b->ruangan_id] ?? 'Ruangan #'.$b->ruangan_id,
                    'kode' => $o['kode'] ?? null, 'nama' => $b->nama, 'jenis' => $o['jenis'] ?? null, 'satuan' => $o['satuan'] ?? null,
                    'is_highalert' => $o['is_highalert'] ?? false, 'nobatch' => $b->nobatch, 'tglkadaluarsa' => $b->tglkadaluarsa->toDateString(),
                    'sisa' => $b->sisa, 'kelompok_id' => $id, 'kelompok' => self::KELOMPOK[$id],
                ];
            });

        return $this->inRoom($rows->filter(fn ($b) => $this->matches($b)))->values()->all();
    }

    public static function freshness(): array
    {
        $max = SimrsStok::max('synced_at');
        $syncedAt = $max ? Carbon::parse($max) : null;
        $last = SyncLog::where('message', 'like', SimrsSyncStokCommand::LOG_PREFIX.'%')->latest('id')->first();

        return [
            'syncedAt' => $syncedAt,
            'stale' => ! $syncedAt || $syncedAt->lt(Carbon::now()->subMinutes(self::STALE_MINUTES)),
            'lastError' => $last && ! $last->ok ? $last : null,
        ];
    }

    /** Batang bertumpuk: selalu semua ruangan, agar bisa dibandingkan. */
    protected function statusChart(): array
    {
        $rooms = $this->matched()->groupBy('ruangan_id')->sortByDesc(fn ($g) => $g->count());

        return [
            'type' => 'bar', 'stacked' => true, 'horizontal' => true,
            'labels' => $rooms->map(fn ($g, $id) => $g->first()['ruangan_nama'] ?? 'Ruangan #'.$id)->values()->all(),
            'datasets' => collect(StokStatus::LABELS)->map(fn ($label, $k) => [
                'label' => $label, 'color' => StokStatus::COLORS[$k], 'data' => $rooms->map(fn ($g) => $g->where('status', $k)->count())->values()->all(),
            ])->values()->all(),
        ];
    }

    /** Tidak dijumlahkan antar ruangan: mutasi Gudang ke Farmasi Central akan terhitung dua kali. */
    protected function usageChart(): array
    {
        $top = $this->inRoom($this->matched())->where('pakai_30hari', '>', 0)->sortByDesc('pakai_30hari')->take(10)->values();

        return [
            'type' => 'bar', 'horizontal' => true,
            'labels' => $top->map(fn ($s) => mb_strimwidth((string) $s['nama'], 0, 34, '…').($this->f['ruangan'] === 'semua' ? ' · '.$s['ruangan_nama'] : ''))->all(),
            'datasets' => [['label' => 'Pemakaian', 'data' => $top->pluck('pakai_30hari')->all()]],
        ];
    }

    protected function all(): Collection
    {
        return $this->all ??= SimrsStok::all()->toBase()->map(fn (SimrsStok $s) => $s->attributesToArray());
    }

    /** Filter jenis, cari, dan high alert (tanpa ruangan dan status). */
    protected function matched(): Collection
    {
        return $this->all()->filter(fn ($s) => $this->matches($s));
    }

    protected function matches(array $s): bool
    {
        return ($this->f['jenis'] === null || $s['jenis'] === $this->f['jenis'])
            && (! $this->f['alert'] || $s['is_highalert'])
            && ($this->f['cari'] === '' || mb_stripos($s['nama'].' '.$s['kode'], $this->f['cari']) !== false);
    }

    protected function inRoom(Collection $rows): Collection
    {
        return $this->f['ruangan'] === 'semua' ? $rows : $rows->where('ruangan_id', (int) config('serenapita.stok.ruangan_'.$this->f['ruangan']));
    }
}
