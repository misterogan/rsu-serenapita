<?php

namespace App\Services\Bpjs;

use App\Console\Commands\SimrsSyncKunjunganCommand;
use App\Models\BpjsSnapshot;
use App\Models\Setting;
use App\Support\Fmt;
use App\Models\SyncLog;
use App\Models\SimrsKunjungan as K;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Agregasi Dasbor Pelayanan & Biaya. Hanya membaca tabel lokal simrs_kunjungan, simrs_item_harian, dan simrs_pembayaran,
 * tidak pernah query ke SIMRS. Hitungan dilakukan di SQL (GROUP BY); persentil dan sensus di PHP agar sama di MySQL/SQLite.
 */
class PelayananReport
{
    public const PERIODS = ['hari' => 'Hari ini', '7hari' => '7 hari', 'bulan' => 'Bulan ini', 'bulanlalu' => 'Bulan lalu', 'rentang' => 'Rentang tanggal'];
    public const PENJAMIN = ['bpjs' => 'BPJS', 'umum' => 'Umum', 'semua' => 'Semua'];
    public const STATUS_COLORS = ['hijau' => '#16a34a', 'kuning' => '#eab308', 'merah' => '#dc2626', 'abu' => '#9ca3af'];
    public const STATUS_LABELS = ['hijau' => 'Hijau', 'kuning' => 'Kuning', 'merah' => 'Merah', 'abu' => 'Abu-abu'];
    public const INSTALASI_COLORS = [1 => '#2563eb', 2 => '#f97316', 3 => '#7c3aed', 4 => '#0891b2', 5 => '#db2777'];
    public const OTHER_COLOR = '#64748b';
    public const BUCKETS = ['< 2 jt' => [0, 2e6], '2–5 jt' => [2e6, 5e6], '5–10 jt' => [5e6, 10e6], '10–20 jt' => [10e6, 20e6], '> 20 jt' => [20e6, null]];
    public const STALE_MINUTES = 30;
    public const LONG_STAY_DAYS = 30;
    /** Jadwal simrs:sync-kunjungan (routes/console.php), untuk teks status data. */
    public const SYNC_EVERY_MINUTES = 15;
    /** Data SIMRS di tabel lokal baru tersedia sejak tanggal ini; pembanding sebelum itu tidak dihitung naik/turun. */
    public const DATA_SINCE = '2026-11-01';

    public Carbon $from;
    public Carbon $to;
    public Carbon $prevFrom;
    public Carbon $prevTo;
    public Carbon $today;

    /** @param array{periode:string, penjamin:string, instalasi:?int, ruangan:?int, kelas:?int, dpjp:?int} $f */
    public function __construct(public array $f, Carbon $from, Carbon $to, ?Carbon $today = null)
    {
        $this->today = ($today ?? Carbon::today())->copy()->startOfDay();
        $this->from = $from->copy()->startOfDay();
        $this->to = $to->copy()->startOfDay();
        [$this->prevFrom, $this->prevTo] = $this->previousPeriod();
    }

    /**
     * Bulan ini: month-to-date vs tanggal yang sama bulan lalu (1–15 Des vs 1–15 Nov).
     * Bulan lalu: bulan penuh sebelumnya. Lainnya: periode sebelumnya yang sama panjang.
     */
    protected function previousPeriod(): array
    {
        $periode = $this->f['periode'] ?? null;
        if ($periode === 'bulan' || $periode === 'bulanlalu') {
            $from = $this->from->copy()->subMonthNoOverflow()->startOfMonth();
            $end = $from->copy()->endOfMonth()->startOfDay();
            if ($periode === 'bulanlalu') {
                return [$from, $end];
            }
            $to = $from->copy()->addDays($this->periodEnd()->day - 1);

            return [$from, $to->gt($end) ? $end : $to];
        }
        $len = (int) $this->from->diffInDays($this->periodEnd()) + 1;
        $prevTo = $this->from->copy()->subDay();

        return [$prevTo->copy()->subDays($len - 1), $prevTo];
    }

    /** Akhir periode efektif: periode yang berakhir di masa depan dipotong di hari ini (minimal tanggal awal). */
    public function periodEnd(): Carbon
    {
        if ($this->to->lte($this->today)) {
            return $this->to->copy();
        }

        return ($this->today->lt($this->from) ? $this->from : $this->today)->copy();
    }

    public static function fromRequest(Request $r, ?Carbon $today = null, string $penjaminDefault = 'bpjs'): self
    {
        $today = ($today ?? Carbon::today())->copy()->startOfDay();
        $periode = array_key_exists((string) $r->query('periode'), self::PERIODS) ? (string) $r->query('periode') : 'bulan';
        [$from, $to] = match ($periode) {
            'hari' => [$today, $today],
            '7hari' => [$today->copy()->subDays(6), $today],
            'bulanlalu' => [$today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()],
            'rentang' => self::range($r, $today),
            default => [$today->copy()->startOfMonth(), $today->copy()->endOfMonth()],
        };
        $id = fn ($k) => ctype_digit((string) $r->query($k)) ? (int) $r->query($k) : null;

        return new self([
            'periode' => $periode,
            'penjamin' => array_key_exists((string) $r->query('penjamin'), self::PENJAMIN) ? (string) $r->query('penjamin') : $penjaminDefault,
            'instalasi' => $id('instalasi'), 'ruangan' => $id('ruangan'), 'kelas' => $id('kelas'), 'dpjp' => $id('dpjp'),
        ], $from, $to, $today);
    }

    protected static function range(Request $r, Carbon $today): array
    {
        $parse = function ($v) {
            try {
                return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? Carbon::createFromFormat('Y-m-d', $v)->startOfDay() : null;
            } catch (\Throwable) {
                return null;
            }
        };
        $from = $parse($r->query('dari')) ?? $today->copy()->startOfMonth();
        $to = $parse($r->query('sampai')) ?? $today;
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        if ($from->diffInDays($to) > 366) {
            $from = $to->copy()->subDays(366);
        }

        return [$from, $to];
    }

    /** Pembanding hanya sah bila seluruh periode sebelumnya jatuh pada/sesudah DATA_SINCE. */
    public function hasComparison(): bool
    {
        return $this->prevFrom->gte(Carbon::parse(self::DATA_SINCE)->startOfDay());
    }

    /** Label rentang ringkas: "2–30 Nov 2026", "28 Okt – 3 Nov 2026", "15 Des 2026". */
    public static function rangeLabel(Carbon $a, Carbon $b): string
    {
        if ($a->isSameDay($b)) {
            return $a->translatedFormat('j M Y');
        }
        if ($a->isSameMonth($b)) {
            return $a->format('j').'–'.$b->translatedFormat('j M Y');
        }

        return $a->translatedFormat($a->isSameYear($b) ? 'j M' : 'j M Y').' – '.$b->translatedFormat('j M Y');
    }

    /** Query string filter, untuk tautan tab/CSV. */
    public function query(): array
    {
        $q = array_filter(['periode' => $this->f['periode'], 'penjamin' => $this->f['penjamin'],
            'instalasi' => $this->f['instalasi'], 'ruangan' => $this->f['ruangan'], 'kelas' => $this->f['kelas'], 'dpjp' => $this->f['dpjp']], fn ($v) => $v !== null);
        if ($this->f['periode'] === 'rentang') {
            $q += ['dari' => $this->from->toDateString(), 'sampai' => $this->to->toDateString()];
        }

        return $q;
    }

    // ---------------------------------------------------------------- dasar

    /** Semua filter global kecuali periode. Pendaftaran batal tidak pernah dihitung. */
    public function base(?string $penjamin = null): Builder
    {
        $penjamin ??= $this->f['penjamin'];

        return DB::table('simrs_kunjungan')->where('is_batal', false)
            ->when($penjamin === 'bpjs', fn ($q) => $q->where('carabayar_id', K::BPJS))
            ->when($penjamin === 'umum', fn ($q) => $q->where('carabayar_id', K::UMUM))
            ->when($this->f['instalasi'], fn ($q, $v) => $q->where('instalasi_id', $v))
            ->when($this->f['ruangan'], fn ($q, $v) => $q->where(fn ($w) => $w->where('ruangan_ranap_id', $v)->orWhere('ruangan_daftar_id', $v)))
            ->when($this->f['kelas'], fn ($q, $v) => $q->where('kelas_ranap_id', $v))
            ->when($this->f['dpjp'], fn ($q, $v) => $q->where(fn ($w) => $w->where('dpjp_id', $v)->orWhere('dokter_id', $v)));
    }

    protected function between(Builder $q, string $col, Carbon $from, Carbon $to): Builder
    {
        return $q->where($col, '>=', $from->toDateTimeString())->where($col, '<', $to->copy()->addDay()->toDateTimeString());
    }

    public function visits(?Carbon $from = null, ?Carbon $to = null): Builder
    {
        return $this->between($this->base(), 'tgl_pendaftaran', $from ?? $this->from, $to ?? $this->to);
    }

    /** Pulang rawat inap: admisi dengan tgl_pulang dalam periode. */
    public function discharged(?Carbon $from = null, ?Carbon $to = null, ?string $penjamin = null): Builder
    {
        return $this->between($this->base($penjamin)->whereNotNull('pasienadmisi_id'), 'tgl_pulang', $from ?? $this->from, $to ?? $this->to);
    }

    /** Pulang rawat jalan & IGD: status periksa Pulang menurut tanggal pendaftaran (sama dengan Laporan Kunjungan Pasien SIMRS). */
    public function dischargedOutpatient(?Carbon $from = null, ?Carbon $to = null): Builder
    {
        return $this->visits($from, $to)->where('status_periksa', K::STATUS_PULANG);
    }

    /** Gabungan kedua kelompok pulang; satu baris per pendaftaran, jadi yang masuk di keduanya dihitung sekali. */
    public function dischargedAll(?Carbon $from = null, ?Carbon $to = null): Builder
    {
        $from ??= $this->from;
        $to ??= $this->to;

        return $this->base()->where(fn ($q) => $q
            ->where(fn ($w) => $this->between($w->where('status_periksa', K::STATUS_PULANG), 'tgl_pendaftaran', $from, $to))
            ->orWhere(fn ($w) => $this->between($w->whereNotNull('pasienadmisi_id'), 'tgl_pulang', $from, $to)));
    }

    /** Jumlah pasien (orang) unik. Null bila ada kunjungan tetapi pasien_hash belum tersinkron. */
    protected function people(Builder $q): ?int
    {
        $n = (int) (clone $q)->distinct()->count('pasien_hash');

        return $n || ! $q->exists() ? $n : null;
    }

    /** KPI pulang beserta jumlah pasien uniknya. */
    public function pulangKpis(?Carbon $from = null, ?Carbon $to = null): array
    {
        return [
            'pulangTotal' => $this->dischargedAll($from, $to)->count(), 'pulangTotalPasien' => $this->people($this->dischargedAll($from, $to)),
            'pulangRj' => $this->dischargedOutpatient($from, $to)->count(), 'pulangRjPasien' => $this->people($this->dischargedOutpatient($from, $to)),
            'pulang' => (int) $this->discharged($from, $to)->distinct()->count('pasienadmisi_id'), 'pulangPasien' => $this->people($this->discharged($from, $to)),
        ];
    }

    /** Grafik batang kunjungan pulang per instalasi pendaftaran. */
    protected function pulangInstalasiChart(): array
    {
        $rows = $this->dischargedAll()->selectRaw('instalasi_id, MAX(instalasi_nama) AS nama, COUNT(*) AS n')->groupBy('instalasi_id')->orderBy('instalasi_id')->get();

        return ['type' => 'bar', 'labels' => $rows->map(fn ($r) => $r->nama ?: 'Lainnya')->all(),
            'datasets' => [['label' => 'Kunjungan pulang', 'color' => '#16a34a', 'data' => $rows->map(fn ($r) => (int) $r->n)->all()]]];
    }

    /** @return list<string> tanggal Y-m-d dalam periode */
    public function days(): array
    {
        $out = [];
        for ($d = $this->from->copy(), $end = $this->periodEnd(); $d->lte($end); $d->addDay()) {
            $out[] = $d->toDateString();
        }

        return $out;
    }

    // ---------------------------------------------------------------- ringkasan

    public function kpis(Carbon $from, Carbon $to): array
    {
        $masuk = $this->between($this->base()->whereNotNull('pasienadmisi_id'), 'tgl_admisi', $from, $to);
        $pulangKpis = $this->pulangKpis($from, $to);
        $pulang = $pulangKpis['pulang'];
        $p = $this->discharged($from, $to)->selectRaw('AVG(lama_rawat_hari) AS alos, SUM(total) AS total,
            SUM(CASE WHEN is_meninggal = 1 THEN 1 ELSE 0 END) AS meninggal')->first();
        $census = $this->census($from, $to);

        return [
            'kunjungan' => $this->visits($from, $to)->count(), 'kunjunganPasien' => $this->people($this->visits($from, $to)),
            'masuk' => (int) (clone $masuk)->distinct()->count('pasienadmisi_id'), 'masukPasien' => $this->people($masuk),
            'alos' => $pulang ? round((float) $p->alos, 1) : null,
            'tagihan' => (float) ($p->total ?? 0),
            'rata' => $pulang ? round((float) $p->total / $pulang) : null,
            'meninggal' => (int) ($p->meninggal ?? 0),
            'bor' => $this->bor($census),
        ] + $pulangKpis;
    }

    protected function inpatientNow(): Builder
    {
        return $this->base()->whereNotNull('pasienadmisi_id')->whereNull('tgl_pulang');
    }

    public function nowInpatient(): int
    {
        return (int) $this->inpatientNow()->distinct()->count('pasienadmisi_id');
    }

    /**
     * Sensus harian: pasien dihitung dirawat pada hari d bila tgl_admisi <= d dan (belum pulang atau tgl_pulang > d).
     * Pasien yang masuk dan pulang di hari yang sama dihitung 1 hari (sama dengan lama rawat minimal 1).
     * Hari setelah hari ini bernilai null.
     *
     * @return array<string, ?int>
     */
    public function census(?Carbon $from = null, ?Carbon $to = null): array
    {
        $from = ($from ?? $this->from)->copy()->startOfDay();
        $to = ($to ?? $this->periodEnd())->copy()->startOfDay();
        $last = $to->lt($this->today) ? $to : $this->today;
        $rows = $this->base()->whereNotNull('pasienadmisi_id')->whereNotNull('tgl_admisi')
            ->where('tgl_admisi', '<', $to->copy()->addDay()->toDateTimeString())
            ->where(fn ($q) => $q->whereNull('tgl_pulang')->orWhere('tgl_pulang', '>=', $from->toDateTimeString()))
            ->select('pasienadmisi_id', DB::raw('MIN(tgl_admisi) AS adm'), DB::raw('MAX(tgl_pulang) AS plg'),
                DB::raw('SUM(CASE WHEN tgl_pulang IS NULL THEN 1 ELSE 0 END) AS open'))
            ->groupBy('pasienadmisi_id')->get();

        $diff = [];
        foreach ($rows as $r) {
            $adm = Carbon::parse($r->adm)->startOfDay();
            if ($r->open || ! $r->plg) {
                $end = $last->copy();
            } else {
                $plg = Carbon::parse($r->plg)->startOfDay();
                $end = $plg->equalTo($adm) ? $plg : $plg->subDay();
            }
            $start = $adm->lt($from) ? $from->copy() : $adm;
            if ($end->gt($last)) {
                $end = $last->copy();
            }
            if ($end->lt($start)) {
                continue;
            }
            $diff[$start->toDateString()] = ($diff[$start->toDateString()] ?? 0) + 1;
            $stop = $end->copy()->addDay()->toDateString();
            $diff[$stop] = ($diff[$stop] ?? 0) - 1;
        }
        $out = [];
        $run = 0;
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $k = $d->toDateString();
            $run += $diff[$k] ?? 0;
            $out[$k] = $d->gt($last) ? null : $run;
        }

        return $out;
    }

    /** BOR = hari rawat ÷ (tempat tidur × hari) × 100. Hanya bila ruangan/kelas tidak difilter (jumlah tempat tidur seluruh RS). */
    public function bor(array $census): ?float
    {
        $beds = (int) Setting::get(SimrsSyncKunjunganCommand::BED_SETTING, 0);
        $days = array_filter($census, fn ($v) => $v !== null);
        if (! $beds || ! $days || $this->f['ruangan'] || $this->f['kelas']) {
            return null;
        }

        return round(array_sum($days) / ($beds * count($days)) * 100, 1);
    }

    /** Pembayaran kasir menurut tgl_pembayaran. Hanya filter penjamin dan instalasi akhir yang berlaku. */
    public function payments(?Carbon $from = null, ?Carbon $to = null): Builder
    {
        return $this->between(DB::table('simrs_pembayaran'), 'tgl_pembayaran', $from ?? $this->from, $to ?? $this->to)
            ->when($this->f['penjamin'] === 'bpjs', fn ($q) => $q->where('carabayar_id', K::BPJS))
            ->when($this->f['penjamin'] === 'umum', fn ($q) => $q->where('carabayar_id', K::UMUM))
            ->when($this->f['instalasi'], fn ($q, $v) => $q->where('instalasi_akhir_id', $v));
    }

    /** Beberapa pembayaran untuk satu pendaftaran = 1 transaksi; pembayaran tanpa pendaftaran (Farmasi) dihitung per pembayaran. */
    protected const KASIR_AGG = 'COUNT(DISTINCT pendaftaran_id) + COALESCE(SUM(CASE WHEN pendaftaran_id IS NULL THEN 1 ELSE 0 END), 0) AS transaksi,
        COALESCE(SUM(total_biayatindakan + total_biayaoa - total_discount), 0) AS nilai, COALESCE(SUM(total_subsidiasuransi), 0) AS dijamin';

    /** pembayaran = jumlah baris (nomor pembayaran), untuk dicocokkan dengan menu kasir. @return array{transaksi:int, pembayaran:int, nilai:float, dijamin:float} */
    public function kasirKpis(?Carbon $from = null, ?Carbon $to = null): array
    {
        $k = $this->payments($from, $to)->selectRaw(self::KASIR_AGG.', COUNT(*) AS pembayaran')->first();

        return ['transaksi' => (int) $k->transaksi, 'pembayaran' => (int) $k->pembayaran, 'nilai' => (float) $k->nilai, 'dijamin' => (float) $k->dijamin];
    }

    /** Grafik batang nilai tagihan kasir per kolom nama; jumlah transaksi ikut di label. */
    protected function kasirChart(string $col, string $color): array
    {
        $rows = $this->payments()->selectRaw("COALESCE($col, 'Lainnya') AS nama, ".self::KASIR_AGG)
            ->groupByRaw("COALESCE($col, 'Lainnya')")->orderByDesc('nilai')->get();

        return ['type' => 'bar', 'money' => true, 'labels' => $rows->map(fn ($r) => $r->nama.' ('.number_format((int) $r->transaksi, 0, ',', '.').' transaksi)')->all(),
            'datasets' => [['label' => 'Nilai tagihan', 'color' => $color, 'data' => $rows->map(fn ($r) => round((float) $r->nilai))->all()]]];
    }

    /** Salah bila simrs_pembayaran masih kosong (belum pernah sync sejak fitur kasir dipasang). */
    public static function kasirSynced(): bool
    {
        return DB::table('simrs_pembayaran')->exists();
    }

    public function ringkasan(): array
    {
        $days = $this->days();
        $visits = $this->visits()->selectRaw('DATE(tgl_pendaftaran) AS d, instalasi_id, MAX(instalasi_nama) AS nama, COUNT(*) AS n')
            ->groupByRaw('DATE(tgl_pendaftaran), instalasi_id')->get();
        $byInst = [];
        foreach ($visits as $v) {
            $id = (int) $v->instalasi_id;
            $byInst[$id]['nama'] = $v->nama ?: 'Lainnya';
            $byInst[$id]['data'][substr($v->d, 0, 10)] = (int) $v->n;
        }
        ksort($byInst);
        $masuk = $this->between($this->base()->whereNotNull('pasienadmisi_id'), 'tgl_admisi', $this->from, $this->to)
            ->selectRaw('DATE(tgl_admisi) AS d, COUNT(DISTINCT pasienadmisi_id) AS n')->groupByRaw('DATE(tgl_admisi)')->pluck('n', 'd');
        $pulang = $this->discharged()->selectRaw('DATE(tgl_pulang) AS d, COUNT(DISTINCT pasienadmisi_id) AS n')->groupByRaw('DATE(tgl_pulang)')->pluck('n', 'd');
        $census = $this->census();
        $labels = array_map(fn ($d) => Carbon::parse($d)->translatedFormat('d M'), $days);
        $series = fn ($map) => array_map(fn ($d) => (int) ($map[$d] ?? 0), $days);

        return [
            'kpi' => $this->kpis($this->from, $this->periodEnd()) + ['dirawat' => $this->nowInpatient(), 'dirawatPasien' => $this->people($this->inpatientNow())],
            'prev' => $this->kpis($this->prevFrom, $this->prevTo),
            'kasir' => $this->kasirKpis($this->from, $this->periodEnd()),
            'kasirPrev' => $this->kasirKpis($this->prevFrom, $this->prevTo),
            'kasirSynced' => self::kasirSynced(),
            'beds' => (int) Setting::get(SimrsSyncKunjunganCommand::BED_SETTING, 0),
            'charts' => [
                'kasirCarabayar' => $this->kasirChart('carabayar_nama', '#16a34a'),
                'kasirInstalasi' => $this->kasirChart('instalasi_akhir', '#2563eb'),
                'kunjungan' => ['type' => 'line', 'labels' => $labels, 'datasets' => array_values(array_map(fn ($id, $x) => [
                    'label' => $x['nama'], 'color' => self::INSTALASI_COLORS[$id] ?? self::OTHER_COLOR, 'data' => $series($x['data']),
                ], array_keys($byInst), $byInst))],
                'masukPulang' => ['type' => 'bar', 'labels' => $labels, 'datasets' => [
                    ['label' => 'Masuk', 'color' => '#2563eb', 'data' => $series($masuk)],
                    ['label' => 'Pulang', 'color' => '#16a34a', 'data' => $series($pulang)],
                ]],
                'pulangInstalasi' => $this->pulangInstalasiChart(),
                'sensus' => ['type' => 'line', 'labels' => $labels, 'datasets' => [
                    ['label' => 'Pasien dirawat', 'color' => '#7c3aed', 'data' => array_values($census)],
                ]],
            ],
            'empty' => ! $visits->count() && ! $masuk->count() && ! $pulang->count() && ! array_filter($census),
        ];
    }

    // ---------------------------------------------------------------- ringkasan pasien

    /**
     * KPI Ringkasan Pasien. Kunjungan = visits() (tanpa batal); RJ/IGD menurut instalasi pendaftaran (sama dengan Laporan Kunjungan SIMRS).
     * RI masuk = admisi menurut tgl_admisi (rumus kpis()); rujuk RI = kunjungan dengan status periksa 433.
     */
    public function pasienKpis(Carbon $from, Carbon $to): array
    {
        $inst = $this->visits($from, $to)->selectRaw('instalasi_id, COUNT(*) AS n')->groupBy('instalasi_id')->pluck('n', 'instalasi_id');
        $masuk = $this->between($this->base()->whereNotNull('pasienadmisi_id'), 'tgl_admisi', $from, $to);
        $kasir = $this->kasirKpis($from, $to);
        $rj = (int) ($inst[K::RJ] ?? 0);
        $igd = (int) ($inst[K::IGD] ?? 0);

        return [
            'kunjungan' => (int) $inst->sum(), 'rj' => $rj, 'igd' => $igd, 'lainnya' => (int) $inst->sum() - $rj - $igd,
            'daftar_ri' => (int) ($inst[K::RI] ?? 0),
            'masuk' => (int) (clone $masuk)->distinct()->count('pasienadmisi_id'),
            'rujuk_ri' => $this->visits($from, $to)->where('status_periksa', K::STATUS_RUJUK_RI)->count(),
            'transaksi' => $kasir['transaksi'], 'nilai' => $kasir['nilai'],
        ];
    }

    /** Donut dengan total di tengah; legend berisi jumlah dan persen. */
    public static function donut(array $map, string $label, array $colors, string $center, bool $money = false): array
    {
        $total = array_sum($map);
        $fmt = fn ($v) => $money ? Fmt::rps($v, 1) : Fmt::n($v);

        return ['type' => 'doughnut', 'money' => $money, 'center' => ['value' => $fmt($total), 'label' => $center],
            'labels' => array_map(fn ($k, $v) => $k.' — '.$fmt($v).' ('.($total > 0 ? Fmt::n($v / $total * 100, $v / $total < 0.1 && $v > 0 ? 1 : 0) : 0).'%)', array_keys($map), $map),
            'datasets' => [['label' => $label, 'data' => array_values($map), 'colors' => array_values($colors)]]];
    }

    public function ringkasanPasien(): array
    {
        $end = $this->periodEnd();
        $bayar = fn ($id) => match ((int) $id) { K::BPJS => 'BPJS', K::UMUM => 'UMUM', default => 'Lainnya' };
        $jenis = fn ($id) => match ((int) $id) { K::RJ => 'Rawat Jalan', K::IGD => 'IGD', default => 'Lainnya' };
        $kpi = $this->pasienKpis($this->from, $end);

        $cb = ['BPJS' => 0, 'UMUM' => 0, 'Lainnya' => 0];
        foreach ($this->visits()->selectRaw('carabayar_id, COUNT(*) AS n')->groupBy('carabayar_id')->get() as $v) {
            $cb[$bayar($v->carabayar_id)] += (int) $v->n;
        }
        $jn = ['Rawat Jalan' => $kpi['rj'], 'IGD' => $kpi['igd'], 'Lainnya' => $kpi['lainnya']];

        $days = $this->days();
        $daily = [];
        foreach ($this->visits()->selectRaw('DATE(tgl_pendaftaran) AS d, carabayar_id, COUNT(*) AS n')->groupByRaw('DATE(tgl_pendaftaran), carabayar_id')->get() as $v) {
            $k = $bayar($v->carabayar_id);
            $daily[$k][substr($v->d, 0, 10)] = ($daily[$k][substr($v->d, 0, 10)] ?? 0) + (int) $v->n;
        }
        $colors = ['BPJS' => '#16a34a', 'UMUM' => '#2563eb', 'Lainnya' => self::OTHER_COLOR];
        $harian = ['type' => 'line', 'stacked' => true, 'labels' => array_map(fn ($d) => Carbon::parse($d)->translatedFormat('d M'), $days), 'datasets' => []];
        foreach ($colors as $k => $c) {
            if ($k !== 'Lainnya' || ! empty($daily[$k])) {
                $harian['datasets'][] = ['label' => $k, 'color' => $c, 'data' => array_map(fn ($d) => (int) ($daily[$k][$d] ?? 0), $days)];
            }
        }

        $poli = $this->visits()->selectRaw('ruangan_daftar_id, MAX(ruangan_daftar_nama) AS nama, COUNT(*) AS n')
            ->groupBy('ruangan_daftar_id')->orderByDesc('n')->orderBy('ruangan_daftar_id')->limit(10)->get();
        $diag = array_values(array_filter($this->topDiagnoses(10), fn ($d) => $d['kode'] !== null));
        $snap = BpjsSnapshot::query()->get(['status', 'pembanding']);

        $bulan = null;
        if ($this->f['periode'] === 'hari') {
            $m = new self(['periode' => 'bulan'] + $this->f, $this->today->copy()->startOfMonth(), $this->today->copy()->endOfMonth(), $this->today);
            $bulan = $m->pasienKpis($m->from, $m->periodEnd()) + ['from' => $m->from, 'to' => $m->periodEnd()];
        }

        return [
            'kpi' => $kpi + ['dirawat' => $this->nowInpatient()],
            'prev' => $this->pasienKpis($this->prevFrom, $this->prevTo),
            'bulan' => $bulan,
            'kasirSynced' => self::kasirSynced(),
            'bpjs' => [
                'aktif' => $snap->count(), 'atas' => $snap->where('status', 'merah')->count(), 'antara' => $snap->where('status', 'kuning')->count(),
                'inacbg' => $snap->where('pembanding', 'inacbg')->count(),
            ],
            'charts' => [
                'carabayar' => self::donut($cb, 'Kunjungan', $colors, 'kunjungan'),
                'jenis' => self::donut($jn, 'Kunjungan', ['#2563eb', '#f97316', self::OTHER_COLOR], 'kunjungan'),
                'harian' => $harian,
                'poli' => ['type' => 'bar', 'horizontal' => true, 'labels' => $poli->map(fn ($p) => $p->nama ?: 'Lainnya')->all(),
                    'datasets' => [['label' => 'Kunjungan', 'color' => '#2563eb', 'data' => $poli->map(fn ($p) => (int) $p->n)->all()]]],
                'diagnosa' => $diag ? ['type' => 'bar', 'horizontal' => true, 'labels' => array_map(fn ($d) => $d['kode'].' '.mb_strimwidth((string) $d['nama'], 0, 40, '…'), $diag),
                    'datasets' => [['label' => 'Pasien pulang', 'color' => '#7c3aed', 'data' => array_column($diag, 'jumlah')]]] : null,
            ],
        ] + self::freshness();
    }

    // ---------------------------------------------------------------- pasien pulang

    public function pulang(): array
    {
        $count = fn (string $col, ?int $limit = null) => $this->discharged()
            ->selectRaw("COALESCE($col, '-') AS k, COUNT(*) AS n")->groupByRaw("COALESCE($col, '-')")
            ->orderByDesc('n')->when($limit, fn ($q) => $q->limit($limit))->pluck('n', 'k')->map(fn ($n) => (int) $n)->all();
        $bar = fn (array $m, string $label, string $color, bool $h = false) => ['type' => 'bar', 'horizontal' => $h, 'labels' => array_keys($m),
            'datasets' => [['label' => $label, 'color' => $color, 'data' => array_values($m)]]];

        $hist = $this->discharged()->selectRaw(implode(', ', array_map(function ($k, $b) {
            [$lo, $hi] = $b;
            $cond = 'total >= '.$lo.($hi !== null ? ' AND total < '.$hi : '');

            return "SUM(CASE WHEN $cond THEN 1 ELSE 0 END) AS b".array_search($k, array_keys(self::BUCKETS));
        }, array_keys(self::BUCKETS), self::BUCKETS)))->first();
        $buckets = [];
        foreach (array_keys(self::BUCKETS) as $i => $k) {
            $buckets[$k] = (int) ($hist->{'b'.$i} ?? 0);
        }
        $status = $this->discharged()->whereNotNull('status_tier')->selectRaw('status_tier AS k, COUNT(*) AS n')->groupBy('status_tier')->pluck('n', 'k');
        $cara = $count('carakeluar_nama');

        return [
            'kpi' => $this->pulangKpis(),
            'charts' => [
                'instalasi' => $this->pulangInstalasiChart(),
                'ruangan' => $bar($count('ruangan_ranap_nama'), 'Pulang rawat inap', '#7c3aed'),
                'kelas' => $bar($count('kelas_ranap_nama'), 'Pulang rawat inap', '#2563eb'),
                'dpjp' => $bar($count('dpjp_nama', 10), 'Pulang rawat inap', '#0891b2', true),
                'cara' => ['type' => 'doughnut', 'labels' => array_keys($cara), 'datasets' => [['label' => 'Cara keluar', 'data' => array_values($cara)]]],
                'tagihan' => $bar($buckets, 'Pulang rawat inap', '#f97316'),
                'status' => ['type' => 'doughnut', 'labels' => array_values(self::STATUS_LABELS),
                    'datasets' => [['label' => 'Status tier', 'data' => array_map(fn ($k) => (int) ($status[$k] ?? 0), array_keys(self::STATUS_COLORS)),
                        'colors' => array_values(self::STATUS_COLORS)]]],
            ],
            'diagnosa' => $this->topDiagnoses(),
            'rows' => $this->pulangRows(500),
            'total' => $this->discharged()->count(),
        ];
    }

    /** Diagnosa utama pulang rawat inap per kode ICD; yang punya nama tanpa kode digabung jadi satu baris di akhir. */
    public function topDiagnoses(int $limit = 10): array
    {
        $agg = 'COUNT(*) AS jumlah, AVG(total) AS rata_tagihan, AVG(lama_rawat_hari) AS rata_lama';
        $row = fn (?string $kode, ?string $nama, object $r) => ['kode' => $kode, 'nama' => $nama, 'jumlah' => (int) $r->jumlah,
            'rata_tagihan' => round((float) $r->rata_tagihan), 'rata_lama' => round((float) $r->rata_lama, 1)];
        $out = $this->discharged()->whereNotNull('diag_kode')
            ->selectRaw('diag_kode, MAX(diag_nama) AS diag_nama, '.$agg)
            ->groupBy('diag_kode')->orderByDesc('jumlah')->orderBy('diag_kode')->limit($limit)->get()
            ->map(fn ($r) => $row($r->diag_kode, $r->diag_nama, $r))->all();
        $none = $this->discharged()->whereNull('diag_kode')->whereNotNull('diag_nama')->selectRaw($agg)->first();
        if ($none && $none->jumlah) {
            $out[] = $row(null, 'Tanpa kode ICD ('.$none->jumlah.')', $none);
        }

        return $out;
    }

    public function pulangRows(?int $limit = null): array
    {
        return $this->discharged()->orderByDesc('tgl_pulang')->when($limit, fn ($q) => $q->limit($limit))
            ->get(['pendaftaran_id', 'tgl_pulang', 'ruangan_ranap_nama', 'kelas_ranap_nama', 'dpjp_nama', 'diag_kode', 'diag_nama', 'diag_sumber',
                'lama_rawat_hari', 'total', 'status_tier', 'carabayar_nama', 'carakeluar_nama'])
            ->map(fn ($r) => (array) $r)->all();
    }

    // ---------------------------------------------------------------- biaya

    public function biaya(): array
    {
        $groups = [];
        foreach ($this->discharged()->pluck('rincian') as $json) {
            foreach ((is_string($json) ? json_decode($json, true) : $json) ?: [] as $g) {
                $groups[$g['kelompok']] = ($groups[$g['kelompok']] ?? 0) + (float) $g['total'];
            }
        }
        arsort($groups);
        $sum = array_sum($groups);

        $perKelas = [];
        foreach ($this->discharged()->orderBy('total')->get(['kelas_ranap_nama', 'total']) as $r) {
            $perKelas[$r->kelas_ranap_nama ?? '-'][] = (float) $r->total;
        }
        ksort($perKelas);
        $kelas = [];
        foreach ($perKelas as $k => $v) {
            $kelas[] = ['kelas' => $k, 'jumlah' => count($v), 'median' => self::percentile($v, 50), 'p75' => self::percentile($v, 75), 'p90' => self::percentile($v, 90)];
        }

        $weeks = [];
        foreach ($this->discharged()->get(['tgl_pulang', 'total']) as $r) {
            $w = Carbon::parse($r->tgl_pulang)->startOfWeek(Carbon::MONDAY)->toDateString();
            $weeks[$w][] = (float) $r->total;
        }
        ksort($weeks);

        return [
            'charts' => [
                'kelompok' => ['type' => 'bar', 'horizontal' => true, 'money' => true, 'labels' => array_keys($groups),
                    'datasets' => [['label' => 'Tagihan', 'color' => '#2563eb', 'data' => array_map(fn ($v) => round($v), array_values($groups))]]],
                'mingguan' => ['type' => 'line', 'money' => true, 'labels' => array_map(fn ($w) => 'Mg '.Carbon::parse($w)->translatedFormat('d M'), array_keys($weeks)),
                    'datasets' => [['label' => 'Rata-rata tagihan', 'color' => '#f97316', 'data' => array_map(fn ($v) => round(array_sum($v) / count($v)), array_values($weeks))]]],
            ],
            'kelompok' => array_map(fn ($k, $v) => ['kelompok' => $k, 'nilai' => $v, 'persen' => $sum ? round($v / $sum * 100, 1) : 0], array_keys($groups), $groups),
            'kelas' => $kelas,
            'tindakan' => $this->topItems('tindakan'),
            'obat' => $this->topItems('obat'),
        ];
    }

    /** Top item dari simrs_item_harian. Filter ruangan/kelas/DPJP tidak berlaku (data per item, bukan per pasien). */
    public function topItems(string $jenis, int $limit = 10): array
    {
        return DB::table('simrs_item_harian')->where('jenis', $jenis)
            ->where('tanggal', '>=', $this->from->toDateString())->where('tanggal', '<=', $this->to->toDateString())
            ->when($this->f['penjamin'] === 'bpjs', fn ($q) => $q->where('carabayar_id', K::BPJS))
            ->when($this->f['penjamin'] === 'umum', fn ($q) => $q->where('carabayar_id', K::UMUM))
            ->when($this->f['instalasi'], fn ($q, $v) => $q->where('instalasi_id', $v))
            ->selectRaw('item_id, MAX(item_nama) AS nama, SUM(qty) AS qty, SUM(nilai) AS nilai')
            ->groupBy('item_id')->orderByDesc('nilai')->limit($limit)->get()
            ->map(fn ($r) => ['nama' => $r->nama, 'qty' => (float) $r->qty, 'nilai' => (float) $r->nilai])->all();
    }

    // ---------------------------------------------------------------- rawat jalan & IGD

    public function rajal(): array
    {
        $q = fn () => $this->visits()->whereIn('instalasi_id', [K::RJ, K::IGD]);
        $totals = $q()->orderBy('total')->pluck('total')->map(fn ($v) => (float) $v)->all();
        $igd = $q()->where('instalasi_id', K::IGD)->selectRaw('COUNT(*) AS n, SUM(CASE WHEN pasienadmisi_id IS NOT NULL THEN 1 ELSE 0 END) AS ranap')->first();

        $perPoli = [];
        foreach ($q()->orderBy('total')->get(['ruangan_daftar_nama', 'total']) as $r) {
            $perPoli[$r->ruangan_daftar_nama ?? '-'][] = (float) $r->total;
        }
        $poli = [];
        foreach ($perPoli as $k => $v) {
            $poli[] = ['poli' => $k, 'kunjungan' => count($v), 'median' => self::percentile($v, 50), 'p90' => self::percentile($v, 90)];
        }
        usort($poli, fn ($a, $b) => [$b['kunjungan'], $a['poli']] <=> [$a['kunjungan'], $b['poli']]);

        $days = $this->days();
        $daily = $q()->selectRaw('DATE(tgl_pendaftaran) AS d, instalasi_id, COUNT(*) AS n')->groupByRaw('DATE(tgl_pendaftaran), instalasi_id')->get();
        $series = fn (int $inst) => array_map(fn ($d) => (int) ($daily->first(fn ($r) => substr($r->d, 0, 10) === $d && (int) $r->instalasi_id === $inst)?->n ?? 0), $days);

        return [
            'rj' => $q()->where('instalasi_id', K::RJ)->count(),
            'rjPasien' => $this->people($q()->where('instalasi_id', K::RJ)),
            'igdPasien' => $this->people($q()->where('instalasi_id', K::IGD)),
            'igd' => (int) ($igd->n ?? 0),
            'igdRanap' => (int) ($igd->ranap ?? 0),
            'median' => self::percentile($totals, 50),
            'poli' => $poli,
            'charts' => [
                'poli' => ['type' => 'bar', 'labels' => array_column($poli, 'poli'),
                    'datasets' => [['label' => 'Kunjungan', 'color' => self::INSTALASI_COLORS[K::RJ], 'data' => array_column($poli, 'kunjungan')]]],
                'harian' => ['type' => 'line', 'labels' => array_map(fn ($d) => Carbon::parse($d)->translatedFormat('d M'), $days), 'datasets' => [
                    ['label' => 'Rawat jalan', 'color' => self::INSTALASI_COLORS[K::RJ], 'data' => $series(K::RJ)],
                    ['label' => 'IGD', 'color' => self::INSTALASI_COLORS[K::IGD], 'data' => $series(K::IGD)],
                ]],
            ],
        ];
    }

    // ---------------------------------------------------------------- kelengkapan klaim (selalu BPJS, kecuali belumBayar)

    public function klaim(): array
    {
        $cols = ['pendaftaran_id', 'ruangan_ranap_nama', 'kelas_ranap_nama', 'hak_kelas', 'tgl_pulang'];
        $list = fn (callable $where) => $where($this->discharged(null, null, 'bpjs'))->orderBy('tgl_pulang')->get($cols)->map(fn ($r) => (array) $r)->all();

        return [
            'tanpaDiagnosa' => $list(fn ($q) => $q->whereNull('diag_kode')->whereNull('diag_nama')), // ketiga sumber kosong
            'tanpaSep' => $list(fn ($q) => $q->where('ada_sep', false)),
            'naikKelas' => $list(fn ($q) => $q->where('naik_kelas', true)),
            'belumBayar' => $this->belumBayar(),
            'kasirSynced' => self::kasirSynced(),
            'lama' => $this->base('bpjs')->whereNotNull('pasienadmisi_id')->whereNull('tgl_pulang')
                ->where('tgl_admisi', '<', $this->today->copy()->subDays(self::LONG_STAY_DAYS)->toDateTimeString())
                ->orderBy('tgl_admisi')->get(['pendaftaran_id', 'ruangan_ranap_nama', 'kelas_ranap_nama', 'dpjp_nama', 'tgl_admisi'])
                ->map(fn ($r) => (array) $r + ['hari' => (int) Carbon::parse($r->tgl_admisi)->startOfDay()->diffInDays($this->today)])->all(),
        ];
    }

    /** Kunjungan tanpa admisi (tgl_pendaftaran) dan rawat inap yang sudah pulang (tgl_pulang) tanpa satu pun pembayaran kasir. Mengikuti filter penjamin; tidak termasuk batal. */
    public function belumBayar(): array
    {
        return $this->base()
            ->where(fn ($q) => $q
                ->where(fn ($w) => $this->between($w->whereNull('pasienadmisi_id'), 'tgl_pendaftaran', $this->from, $this->to))
                ->orWhere(fn ($w) => $this->between($w->whereNotNull('pasienadmisi_id'), 'tgl_pulang', $this->from, $this->to)))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('simrs_pembayaran')->whereColumn('simrs_pembayaran.pendaftaran_id', 'simrs_kunjungan.pendaftaran_id'))
            ->get(['pendaftaran_id', 'pasienadmisi_id', 'instalasi_nama', 'ruangan_daftar_nama', 'ruangan_ranap_nama', 'carabayar_nama', 'tgl_pendaftaran', 'tgl_pulang', 'status_periksa', 'total'])
            ->map(fn ($r) => [
                'pendaftaran_id' => $r->pendaftaran_id,
                'instalasi' => $r->pasienadmisi_id ? 'Rawat Inap' : $r->instalasi_nama,
                'ruangan' => $r->pasienadmisi_id ? $r->ruangan_ranap_nama : $r->ruangan_daftar_nama,
                'carabayar' => $r->carabayar_nama,
                'tanggal' => $r->pasienadmisi_id ? $r->tgl_pulang : $r->tgl_pendaftaran,
                'status' => $r->pasienadmisi_id || $r->status_periksa === K::STATUS_PULANG ? 'Pulang' : 'Belum pulang',
                'total' => (float) $r->total,
            ])->sortBy('tanggal')->values()->all();
    }

    // ---------------------------------------------------------------- pendukung

    /** Pilihan dropdown dari data lokal. */
    public static function options(): array
    {
        $pairs = function (array $cols) {
            $out = [];
            foreach ($cols as [$id, $nama]) {
                foreach (DB::table('simrs_kunjungan')->whereNotNull($id)->select($id.' AS id', DB::raw('MAX('.$nama.') AS nama'))->groupBy($id)->get() as $r) {
                    $out[(int) $r->id] = $r->nama ?: '#'.$r->id;
                }
            }
            asort($out);

            return $out;
        };

        return [
            'instalasi' => $pairs([['instalasi_id', 'instalasi_nama']]),
            'ruangan' => $pairs([['ruangan_ranap_id', 'ruangan_ranap_nama'], ['ruangan_daftar_id', 'ruangan_daftar_nama']]),
            'kelas' => $pairs([['kelas_ranap_id', 'kelas_ranap_nama']]),
            'dpjp' => $pairs([['dpjp_id', 'dpjp_nama'], ['dokter_id', 'dokter_nama']]),
            'ruanganInstalasi' => self::ruanganInstalasi(),
        ];
    }

    /** ruangan_id => [instalasi_id, ...], sesuai cara filter ruangan + instalasi digabung di visits(). */
    public static function ruanganInstalasi(): array
    {
        $map = [];
        foreach (['ruangan_ranap_id', 'ruangan_daftar_id'] as $col) {
            foreach (DB::table('simrs_kunjungan')->whereNotNull($col)->whereNotNull('instalasi_id')->select($col.' AS r', 'instalasi_id AS i')->distinct()->get() as $row) {
                $map[(int) $row->r][(int) $row->i] = (int) $row->i;
            }
        }

        return array_map('array_values', $map);
    }

    /** Persentil dengan interpolasi linier. $sorted harus terurut naik. */
    public static function percentile(array $sorted, float $p): ?float
    {
        $n = count($sorted);
        if (! $n) {
            return null;
        }
        $sorted = array_values($sorted);
        $pos = ($n - 1) * $p / 100;
        $lo = (int) floor($pos);
        $hi = (int) ceil($pos);

        return round($sorted[$lo] + ($sorted[$hi] - $sorted[$lo]) * ($pos - $lo), 2);
    }

    /** "Data per": MAX(synced_at) tabel lokal; cache hanya pelengkap bila tabel masih kosong. */
    public static function freshness(): array
    {
        $max = DB::table('simrs_kunjungan')->max('synced_at');
        $cached = Cache::get(SimrsSyncKunjunganCommand::CACHE_KEY);
        $syncedAt = $max ? Carbon::parse($max) : ($cached ? Carbon::parse($cached) : null);
        $last = SyncLog::where('message', 'like', SimrsSyncKunjunganCommand::LOG_PREFIX.'%')->latest('id')->first();

        return [
            'syncedAt' => $syncedAt,
            'stale' => ! $syncedAt || $syncedAt->lt(Carbon::now()->subMinutes(self::STALE_MINUTES)),
            'lastError' => $last && ! $last->ok ? $last : null,
            'staleMinutes' => self::STALE_MINUTES,
        ];
    }
}
