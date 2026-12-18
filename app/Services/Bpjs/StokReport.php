<?php

namespace App\Services\Bpjs;

use App\Console\Commands\SimrsSyncStokCommand;
use App\Models\SimrsStok;
use App\Models\SimrsStokBatch;
use App\Models\StokSnapshotHarian;
use App\Models\SyncLog;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Data tab Stok Obat. Hanya membaca tabel lokal (simrs_stok, simrs_stok_batch, stok_snapshot_harian), tidak pernah ke SIMRS. */
class StokReport
{
    public const RUANGAN = ['central' => 'Farmasi Central', 'gudang' => 'Gudang Farmasi', 'semua' => 'Semua'];
    public const KELOMPOK = ['lewat' => 'Sudah kedaluwarsa', 'lt30' => '< 30 hari', 'lt90' => '30–90 hari'];
    public const ABC = ['A' => 'A', 'B' => 'B', 'C' => 'C'];
    public const VEN = ['V' => 'Vital', 'E' => 'Esensial', 'N' => 'Non-esensial', '-' => 'Lainnya / kosong'];
    public const CEK = ['nol_setting' => 'Dipakai, min & maks 0', 'ganda' => 'Setting rak ganda'];
    public const STALE_MINUTES = 30;
    public const SYNC_EVERY_MINUTES = 15;
    public const MAX_ROWS = 200;
    public const ED_DEKAT_HARI = 90;
    /** ED di luar rentang ini dianggap tidak wajar dan tidak masuk nilai kedaluwarsa. */
    public const ED_MIN = '2000-01-01';
    public const ED_MAKS_TAHUN = 20;
    public const TREN_MIN_HARI = 7;

    protected ?Collection $all = null;

    protected ?Collection $enriched = null;

    protected ?array $abc = null;

    /** @param array{ruangan: string, jenis: ?string, status: ?string, cari: string, alert: bool, abc?: ?string, ven?: ?string, cek?: ?string, ruangan_id?: int} $f */
    public function __construct(public readonly array $f)
    {
    }

    public static function fromRequest(Request $r): self
    {
        $str = fn (string $k) => is_string($r->query($k)) ? trim($r->query($k)) : '';
        $pick = fn (string $k, array $opts) => isset($opts[$str($k)]) ? $str($k) : null;

        return new self([
            'ruangan' => $pick('ruangan', self::RUANGAN) ?? 'central',
            'jenis' => $str('jenis') !== '' ? $str('jenis') : null,
            'status' => $pick('status', StokStatus::LABELS),
            'cari' => mb_substr($str('cari'), 0, 100),
            'alert' => $r->boolean('alert'),
            'abc' => $pick('abc', self::ABC),
            'ven' => $pick('ven', self::VEN),
            'cek' => $pick('cek', self::CEK),
        ]);
    }

    /** Satu ruangan menurut id (0 = semua ruangan) tanpa filter lain; dipakai snapshot harian. */
    public static function forRoom(int $ruanganId): self
    {
        return new self(['ruangan' => 'semua', 'ruangan_id' => $ruanganId, 'jenis' => null, 'status' => null, 'cari' => '', 'alert' => false]);
    }

    /** Parameter filter aktif, untuk tautan CSV dan tautan filter. */
    public function query(): array
    {
        return array_filter(['alert' => $this->f['alert'] ? 1 : null] + $this->f, fn ($v) => $v !== null && $v !== '' && $v !== false);
    }

    public function data(): array
    {
        $rows = $this->rows();
        $sum = fn (string $k) => round(array_sum(array_column($rows, $k)), 2);
        $batches = $this->batches();
        $count = $this->enriched()->countBy('status');
        $group = collect($batches)->countBy('kelompok_id');

        return [
            'f' => $this->f,
            'jenisOptions' => $this->all()->pluck('jenis')->filter()->unique()->sort()->values()->all(),
            'rupiah' => $this->rupiah(),
            'vital' => $this->vital(),
            'kpi' => [
                'habis' => $count[StokStatus::HABIS] ?? 0, 'minimal' => $count[StokStatus::MINIMAL] ?? 0, 'kritis' => $count[StokStatus::KRITIS] ?? 0, 'waspada' => $count[StokStatus::WASPADA] ?? 0,
                'lewat' => $group['lewat'] ?? 0, 'lt30' => $group['lt30'] ?? 0, 'vital_habis' => $this->vitalHabis(),
            ],
            'charts' => [
                'status' => $this->statusChart(),
                'statusDonut' => PelayananReport::donut(array_combine(StokStatus::LABELS, array_map(fn ($k) => $count[$k] ?? 0, array_keys(StokStatus::LABELS))),
                    'Obat/alkes', StokStatus::COLORS, 'obat/alkes'),
                'abcPersediaan' => PelayananReport::donut(array_combine(array_map(fn ($k) => 'Kelas '.$k, array_keys(self::ABC)),
                    array_map(fn ($k) => round($this->enriched()->where('abc', $k)->sum('nilai'), 2), array_keys(self::ABC))),
                    'Nilai persediaan', ['#2563eb', '#f97316', '#64748b'], 'nilai persediaan', true),
            ],
            'abc' => $this->abc(),
            'cek' => $this->kelengkapan(),
            'tren' => $this->tren(),
            'rows' => array_slice($rows, 0, self::MAX_ROWS), 'total' => count($rows),
            // Satu baris per ruangan × obat (baris ganda setting rak di view SIMRS dihitung 1x).
            'totals' => ['stok' => $sum('stok'), 'dipesan' => $sum('dipesan'), 'tersedia' => $sum('tersedia'), 'nilai' => $sum('nilai')],
            'batches' => array_slice($batches, 0, self::MAX_ROWS), 'batchTotal' => count($batches),
        ] + self::freshness();
    }

    /** Tabel utama: menurut prioritas status, lalu sisa hari terkecil. Stok Gudang/Central yang dipakai = tersedia (bukan stok total). */
    public function rows(): array
    {
        $prio = array_flip(array_keys(StokStatus::LABELS));

        return $this->enriched()
            ->when($this->f['status'], fn ($c, $s) => $c->where('status', $s))
            ->when($this->f['abc'] ?? null, fn ($c, $k) => $c->where('abc', $k))
            ->when($this->f['ven'] ?? null, fn ($c, $k) => $c->where('ven_key', $k))
            ->when($this->f['cek'] ?? null, fn ($c, $k) => $c->filter(fn ($s) => $this->cek($s, $k)))
            ->sort(fn ($a, $b) => [$prio[$a['status']] ?? 99, $a['sisa_hari'] ?? INF, -$a['per_hari'], $a['nama']]
                <=> [$prio[$b['status']] ?? 99, $b['sisa_hari'] ?? INF, -$b['per_hari'], $b['nama']])
            ->values()->all();
    }

    /** Batch lewat atau mendekati kedaluwarsa (sampai 90 hari). Filter status tidak berlaku di sini. */
    public function batches(): array
    {
        $today = Carbon::today();
        $info = $this->all()->keyBy('obatalkes_id');
        $rooms = $this->all()->pluck('ruangan_nama', 'ruangan_id');
        $rows = SimrsStokBatch::whereDate('tglkadaluarsa', '<=', $today->copy()->addDays(self::ED_DEKAT_HARI)->toDateString())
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

    /**
     * Kartu rupiah. Persediaan = Σ stok total × harga. Tidak bergerak = status "Tidak bergerak". Hari persediaan = nilai persediaan ÷
     * rata-rata nilai pemakaian per hari (lihat pakaiNilai). Baris tanpa harga tidak dihitung.
     */
    public function rupiah(): array
    {
        $rows = $this->enriched()->whereNotNull('harga');
        $persediaan = round($rows->sum(fn ($s) => $s['stok'] * $s['harga']), 2);
        $pakaiHari = $rows->sum(fn ($s) => $this->pakaiNilai($s)) / (int) config('serenapita.stok.pemakaian_hari');

        return [
            'persediaan' => $persediaan,
            'tidak_bergerak' => round($rows->where('status', StokStatus::DIAM)->sum(fn ($s) => $s['stok'] * $s['harga']), 2),
            'hari' => $pakaiHari > 0 ? round($persediaan / $pakaiHari, 1) : null,
            'tanpa_harga' => $this->enriched()->whereNull('harga')->count(),
        ] + $this->nilaiKedaluwarsa();
    }

    /**
     * Nilai batch kedaluwarsa (ED < hari ini) dan ED 0–90 hari, per ruangan × obat dibatasi stok total obat itu: min(sisa batch, stok) × harga.
     * Batch sisa ≤ 0 diabaikan. ED tidak wajar (kosong, < 2000, > 20 tahun lagi) dan batch tanpa obat/harga di simrs_stok tidak dihitung, hanya dicatat jumlahnya.
     */
    public function nilaiKedaluwarsa(): array
    {
        $today = Carbon::today();
        $dekat = $today->copy()->addDays(self::ED_DEKAT_HARI);
        $maks = $today->copy()->addYears(self::ED_MAKS_TAHUN);
        $info = $this->inRoom($this->all())->keyBy(fn ($s) => $s['ruangan_id'].'-'.$s['obatalkes_id']);
        $lewat = $hampir = [];
        $tidakWajar = $tanpaHarga = 0;
        $q = SimrsStokBatch::where('sisa', '>', 0)->when($this->roomId(), fn ($q, $id) => $q->where('ruangan_id', $id));
        foreach ($q->get(['ruangan_id', 'obatalkes_id', 'tglkadaluarsa', 'sisa']) as $b) {
            $k = (int) $b->ruangan_id.'-'.(int) $b->obatalkes_id;
            $o = $info[$k] ?? null;
            if ($o && ! $this->matches($o)) {
                continue;
            }
            $ed = $b->tglkadaluarsa;
            if (! $ed || $ed->lt(self::ED_MIN) || $ed->gt($maks)) {
                $tidakWajar++;
                continue;
            }
            if ($ed->gt($dekat)) {
                continue;
            }
            if (! $o || $o['harga'] === null) {
                $tanpaHarga++;
                continue;
            }
            if ($ed->lt($today)) {
                $lewat[$k] = ($lewat[$k] ?? 0) + $b->sisa;
            } else {
                $hampir[$k] = ($hampir[$k] ?? 0) + $b->sisa;
            }
        }
        $nilaiLewat = $nilaiHampir = 0.0;
        foreach (array_unique(array_merge(array_keys($lewat), array_keys($hampir))) as $k) {
            $stok = max(0.0, (float) $info[$k]['stok']);
            $e = min($lewat[$k] ?? 0, $stok);
            $nilaiLewat += $e * $info[$k]['harga'];
            $nilaiHampir += min($hampir[$k] ?? 0, $stok - $e) * $info[$k]['harga'];
        }

        return ['kedaluwarsa' => round($nilaiLewat, 2), 'ed90' => round($nilaiHampir, 2), 'batch_tidak_wajar' => $tidakWajar, 'batch_tanpa_harga' => $tanpaHarga];
    }

    /** Obat VEN Vital yang Habis / Di bawah minimal / Kritis, sisa hari terkecil dulu. Filter status/ABC tabel tidak berlaku. */
    public function vital(): array
    {
        return $this->enriched()
            ->filter(fn ($s) => $s['ven_key'] === 'V' && in_array($s['status'], [StokStatus::HABIS, StokStatus::MINIMAL, StokStatus::KRITIS], true))
            ->sort(fn ($a, $b) => [$a['sisa_hari'] ?? INF, $a['nama']] <=> [$b['sisa_hari'] ?? INF, $b['nama']])
            ->values()->all();
    }

    public function vitalHabis(): int
    {
        return $this->enriched()->where('ven_key', 'V')->where('status', StokStatus::HABIS)->count();
    }

    /**
     * Analisis ABC per obat dari nilai pemakaian 30 hari (pakaiNilai). Kelas dihitung dari semua obat di ruangan aktif;
     * grafik, matriks, dan 10 terbesar mengikuti filter jenis/cari/high alert.
     */
    public function abc(): array
    {
        $obat = $this->enriched()->groupBy('obatalkes_id')->map(fn ($g) => [
            'nama' => $g->first()['nama'], 'abc' => $g->first()['abc'], 'ven_key' => $g->first()['ven_key'],
            'nilai' => $g->sum(fn ($s) => $this->pakaiNilai($s)),
        ]);
        $matrix = [];
        foreach (self::ABC as $k => $_) {
            foreach (self::VEN as $v => $__) {
                $matrix[$k][$v] = $obat->where('abc', $k)->where('ven_key', $v)->count();
            }
        }
        $top = $obat->where('nilai', '>', 0)->sortByDesc('nilai')->take(10)->values();

        return [
            'matrix' => $matrix,
            'top' => $top->all(),
            'total' => round($obat->sum('nilai'), 2),
            'charts' => [
                'jumlah' => ['type' => 'bar', 'labels' => array_keys(self::ABC),
                    'datasets' => [['label' => 'Jumlah obat', 'data' => collect(self::ABC)->keys()->map(fn ($k) => $obat->where('abc', $k)->count())->all()]]],
                'nilai' => ['type' => 'bar', 'money' => true, 'labels' => array_keys(self::ABC),
                    'datasets' => [['label' => 'Nilai pemakaian', 'data' => collect(self::ABC)->keys()->map(fn ($k) => round($obat->where('abc', $k)->sum('nilai'), 2))->all()]]],
            ],
        ];
    }

    /** Kelas ABC dari nilai per obat: urut menurun, kumulatif SEBELUM obat ditambahkan < 80% = A, < 95% = B, sisanya (dan nilai 0) C. */
    public static function classify(array $nilai): array
    {
        arsort($nilai);
        $total = array_sum($nilai);
        $cum = 0.0;
        $out = [];
        foreach ($nilai as $id => $v) {
            $p = $total > 0 ? round($cum / $total, 9) : 1;
            $out[$id] = $v <= 0 ? 'C' : ($p < 0.80 ? 'A' : ($p < 0.95 ? 'B' : 'C'));
            $cum += $v;
        }

        return $out;
    }

    /** Kelengkapan setting: dipakai tapi min & maks 0, dan baris ganda setting rak (jumlah obat dari sync terakhir). */
    public function kelengkapan(): array
    {
        return collect(self::CEK)->map(fn ($_, $k) => $this->enriched()->filter(fn ($s) => $this->cek($s, $k))->count())->all();
    }

    /** Tren dari stok_snapshot_harian untuk ruangan aktif; grafik baru tampil setelah ada TREN_MIN_HARI tanggal. */
    public function tren(): array
    {
        $snap = StokSnapshotHarian::where('ruangan_id', $this->roomId() ?? 0)->orderBy('tanggal')->get();
        $labels = $snap->map(fn ($s) => $s->tanggal->translatedFormat('d M'))->all();

        return [
            'jumlah' => $snap->count(),
            'sejak' => $snap->first()?->tanggal,
            'charts' => $snap->count() < self::TREN_MIN_HARI ? null : [
                'nilai' => ['type' => 'line', 'money' => true, 'labels' => $labels, 'datasets' => [['label' => 'Nilai persediaan', 'data' => $snap->pluck('nilai_persediaan')->all()]]],
                'vital' => ['type' => 'line', 'labels' => $labels, 'datasets' => [['label' => 'Vital habis', 'color' => StokStatus::COLORS[StokStatus::HABIS],
                    'data' => $snap->pluck('jumlah_vital_habis')->all()]]],
            ],
        ];
    }

    /** Satu baris snapshot harian untuk ruangan ini. */
    public function snapshot(): array
    {
        $r = $this->rupiah();
        $count = $this->enriched()->countBy('status');

        return [
            'nilai_persediaan' => $r['persediaan'], 'nilai_kedaluwarsa' => $r['kedaluwarsa'], 'nilai_ed_90' => $r['ed90'],
            'nilai_tidak_bergerak' => $r['tidak_bergerak'], 'hari_persediaan' => $r['hari'],
            'jumlah_habis' => $count[StokStatus::HABIS] ?? 0, 'jumlah_vital_habis' => $this->vitalHabis(),
            'jumlah_di_bawah_minimal' => $count[StokStatus::MINIMAL] ?? 0,
        ];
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

    /** VEN SIMRS → V/E/N/-: huruf kecil, buang spasi/tanda hubung/titik, lalu cocokkan ejaan yang dikenal; selain itu "—". */
    public static function venKey(?string $ven): string
    {
        $flat = preg_replace('/[\s.\-]+/u', '', mb_strtolower((string) $ven));

        return match ($flat) {
            'vital' => 'V',
            'esensial', 'essensial' => 'E',
            'nonesensial', 'nonessensial' => 'N',
            default => '-',
        };
    }

    /**
     * Nilai pemakaian 30 hari = qty × harga. Di filter "Semua", mutasi keluar Gudang TIDAK dihitung karena sudah terhitung lagi
     * sebagai pemakaian ruangan pelayanan (Farmasi Central). Di filter Gudang tetap dipakai.
     */
    public function pakaiNilai(array $s): float
    {
        if ($s['harga'] === null || ($this->roomId() === null && (int) $s['ruangan_id'] === $this->gudangId())) {
            return 0.0;
        }

        return (float) $s['pakai_30hari'] * $s['harga'];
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

    /** Baris ruangan aktif + filter jenis/cari/high alert, dilengkapi kolom turunan. Belum difilter status/ABC/VEN/kelengkapan. */
    protected function enriched(): Collection
    {
        if ($this->enriched) {
            return $this->enriched;
        }
        $stok = $this->all()->groupBy('obatalkes_id')->map(fn ($g) => $g->pluck('tersedia', 'ruangan_id'));
        $gudangId = $this->gudangId();
        $centralId = (int) config('serenapita.stok.ruangan_central');
        $abc = $this->abcMap();

        return $this->enriched = $this->inRoom($this->matched())->map(function (array $s) use ($stok, $gudangId, $centralId, $abc) {
            $gudang = $stok[$s['obatalkes_id']][$gudangId] ?? 0.0;
            $central = $stok[$s['obatalkes_id']][$centralId] ?? 0.0;
            $min = (float) $s['min_stok'];

            return $s + [
                'status_label' => StokStatus::LABELS[$s['status']] ?? $s['status'],
                'nilai' => $s['harga'] === null ? null : round($s['stok'] * $s['harga'], 2),
                'stok_gudang' => $gudang,
                'tindakan' => StokStatus::tindakan((int) $s['ruangan_id'], $s['status'], $s['per_hari'], $gudang, max(0.0, $min - $s['tersedia'])),
                'saran' => StokStatus::saran($s['per_hari'], $central + $gudang, $min),
                'abc' => $abc[$s['obatalkes_id']] ?? 'C',
                'ven_key' => self::venKey($s['ven']),
            ];
        });
    }

    /** Kelas ABC per obat dari semua obat di ruangan aktif (tidak terpengaruh filter jenis/cari). */
    protected function abcMap(): array
    {
        return $this->abc ??= self::classify($this->inRoom($this->all())->groupBy('obatalkes_id')
            ->map(fn ($g) => $g->sum(fn ($s) => $this->pakaiNilai($s)))->all());
    }

    protected function cek(array $s, string $k): bool
    {
        return match ($k) {
            'nol_setting' => $s['pakai_30hari'] > 0 && ! ($s['min_stok'] > 0) && ! ($s['maks_stok'] > 0),
            'ganda' => ($s['setting_ganda'] ?? 0) > 0,
            default => true,
        };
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

    /** null = semua ruangan. */
    protected function roomId(): ?int
    {
        if (array_key_exists('ruangan_id', $this->f)) {
            return (int) $this->f['ruangan_id'] ?: null;
        }

        return $this->f['ruangan'] === 'semua' ? null : (int) config('serenapita.stok.ruangan_'.$this->f['ruangan']);
    }

    protected function gudangId(): int
    {
        return (int) config('serenapita.stok.ruangan_gudang');
    }

    protected function inRoom(Collection $rows): Collection
    {
        $id = $this->roomId();

        return $id === null ? $rows : $rows->where('ruangan_id', $id);
    }
}
