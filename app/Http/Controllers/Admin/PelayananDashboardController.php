<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Services\Bpjs\PelayananReport;
use App\Services\Bpjs\StokReport;
use Illuminate\Http\Request;

/** Dasbor Pelayanan & Biaya Pasien. Semua angka dari tabel lokal (diisi simrs:sync-kunjungan dan simrs:sync-stok); tidak ada query ke SIMRS. */
class PelayananDashboardController extends Controller
{
    /** Semua tab yang bisa dimuat lewat route. Yang tampil di menu diatur config/dashboard.php 'tabs'. */
    public const TABS = [
        'pasien' => 'Ringkasan Pasien',
        'ringkasan' => 'Ringkasan', 'pulang' => 'Pasien Pulang', 'biaya' => 'Biaya',
        'rajal' => 'Rawat Jalan & IGD', 'tier' => 'Monitoring Tier', 'klaim' => 'Kelengkapan Klaim',
        'stok' => 'Stok Obat',
    ];

    /** Tab dan laporan yang memakai hak akses modul stok; sisanya modul bpjs. */
    public const STOK = ['stok', 'kedaluwarsa'];

    /** Kolom CSV per laporan: [judul, kolom => label]. */
    public const EXPORTS = [
        'pulang' => ['Daftar pulang rawat inap', ['pendaftaran_id' => 'ID pendaftaran', 'tgl_pulang' => 'Tanggal pulang', 'ruangan_ranap_nama' => 'Ruangan',
            'kelas_ranap_nama' => 'Kelas', 'dpjp_nama' => 'DPJP', 'diag_kode' => 'Kode diagnosa', 'diag_nama' => 'Diagnosa', 'diag_sumber' => 'Sumber diagnosa', 'lama_rawat_hari' => 'Lama rawat (hari)',
            'total' => 'Tagihan', 'status_tier' => 'Status', 'carabayar_nama' => 'Penjamin', 'carakeluar_nama' => 'Cara keluar']],
        'diagnosa' => ['Top diagnosa utama pulang rawat inap', ['kode' => 'Kode', 'nama' => 'Diagnosa', 'jumlah' => 'Jumlah', 'rata_tagihan' => 'Rata-rata tagihan', 'rata_lama' => 'Rata-rata lama rawat']],
        'poli' => ['Kunjungan rawat jalan & IGD per poli', ['poli' => 'Poli/ruangan', 'kunjungan' => 'Kunjungan', 'median' => 'Median tagihan', 'p90' => 'P90 tagihan']],
        'klaim' => ['Kelengkapan data klaim BPJS', ['masalah' => 'Masalah', 'pendaftaran_id' => 'ID pendaftaran', 'ruangan_ranap_nama' => 'Ruangan',
            'kelas_ranap_nama' => 'Kelas', 'hak_kelas' => 'Hak kelas', 'tgl_pulang' => 'Tanggal pulang']],
        'belumbayar' => ['Belum ada pembayaran kasir', ['pendaftaran_id' => 'ID pendaftaran', 'instalasi' => 'Instalasi', 'ruangan' => 'Ruangan',
            'carabayar' => 'Cara bayar', 'tanggal' => 'Tanggal daftar/pulang', 'status' => 'Status', 'total' => 'Tagihan berjalan']],
        'stok' => ['Stok obat dan alkes', ['ruangan_nama' => 'Ruangan', 'kode' => 'Kode', 'nama' => 'Nama', 'jenis' => 'Jenis', 'ven' => 'VEN', 'abc' => 'ABC', 'stok' => 'Stok Total', 'dipesan' => 'Stok Dipesan',
            'tersedia' => 'Stok Tersedia', 'min_stok' => 'Min', 'maks_stok' => 'Maks', 'satuan' => 'Satuan', 'harga' => 'Harga netto', 'nilai' => 'Nilai stok',
            'pakai_30hari' => 'Pemakaian 30 hari', 'per_hari' => 'Pemakaian per hari', 'sisa_hari' => 'Sisa hari', 'status_label' => 'Status',
            'stok_gudang' => 'Stok tersedia Gudang Farmasi', 'tindakan' => 'Tindak lanjut', 'saran' => 'Saran jumlah (kasar)']],
        'kedaluwarsa' => ['Batch kedaluwarsa dan mendekati (perkiraan, cek di kartu stok)', ['kode' => 'Kode', 'nama' => 'Nama', 'ruangan_nama' => 'Ruangan',
            'nobatch' => 'No. batch', 'tglkadaluarsa' => 'Tanggal kedaluwarsa', 'sisa' => 'Sisa', 'satuan' => 'Satuan', 'kelompok' => 'Kelompok']],
    ];

    public function index(Request $request)
    {
        $user = $request->user();
        $tabs = array_filter(self::menuTabs(), fn ($k) => $user->canModule(self::module($k)), ARRAY_FILTER_USE_KEY);
        $monitor = $request->boolean('monitor');
        $mon = ['monitor' => $monitor, 'monitorCfg' => config('dashboard.monitor')];
        if (! $user->canModule('bpjs')) {
            return view('admin.bpjs.pelayanan', ['full' => false, 'q' => [], 'tabs' => $tabs] + $mon);
        }
        if ($monitor && ! $request->query->has('periode')) {
            $request->query->set('periode', 'hari');   // mode monitor: hari ini vs kemarin; bisa diganti ?periode=bulan
        }
        $r = PelayananReport::fromRequest($request, null, self::penjaminDefault());

        return view('admin.bpjs.pelayanan', [
            'full' => true, 'r' => $r, 'q' => $r->query(), 'tabs' => $tabs, 'options' => PelayananReport::options(),
            'isAdmin' => BpjsTierController::isAdmin($user), 'penjaminDefault' => self::penjaminDefault(),
        ] + $mon + PelayananReport::freshness());
    }

    /** Tab yang tampil di menu, urut sesuai config/dashboard.php; kunci yang tidak dikenal diabaikan. */
    public static function menuTabs(): array
    {
        $out = [];
        foreach ((array) config('dashboard.tabs', []) as $k => $label) {
            if (isset(self::TABS[$k])) {
                $out[$k] = $label;
            }
        }

        return $out ?: self::TABS;
    }

    protected static function penjaminDefault(): string
    {
        $p = (string) config('dashboard.penjamin_default', 'bpjs');

        return isset(PelayananReport::PENJAMIN[$p]) ? $p : 'bpjs';
    }

    /** Isi satu tab (HTML), dimuat lewat JavaScript saat tab dibuka. */
    public function section(Request $request, string $tab)
    {
        abort_unless(isset(self::TABS[$tab]), 404);
        $this->authorizeModule($request, $tab);
        if ($tab === 'stok') {
            $s = StokReport::fromRequest($request);

            return view('admin.bpjs.tab-stok', $s->data() + ['sq' => $s->query()]);
        }
        if ($tab === 'pasien') {
            $r = PelayananReport::fromRequest($request, null, self::penjaminDefault());

            return view('admin.bpjs.tab-pasien', $r->ringkasanPasien() + ['r' => $r, 'q' => $r->query()]);
        }
        if ($tab === 'tier') {
            return view('admin.bpjs._monitor', app(BpjsDashboardController::class)->monitorData($request) + ['embedded' => true]);
        }
        $r = PelayananReport::fromRequest($request);
        $data = match ($tab) {
            'ringkasan' => $r->ringkasan(),
            'pulang' => $r->pulang(),
            'biaya' => $r->biaya(),
            'rajal' => $r->rajal(),
            'klaim' => $r->klaim(),
        };

        return view('admin.bpjs.tab-'.$tab, $data + ['r' => $r, 'q' => $r->query()]);
    }

    /** Unduh satu tabel sebagai CSV (pola sama dengan Dasbor manajemen). */
    public function export(Request $request, string $report)
    {
        abort_unless(isset(self::EXPORTS[$report]), 404);
        $this->authorizeModule($request, $report);
        [$title, $cols] = self::EXPORTS[$report];
        if (self::module($report) === 'stok') {
            $s = StokReport::fromRequest($request);
            $at = StokReport::freshness()['syncedAt'];

            return $this->csv($report === 'stok' ? $s->rows() : $s->batches(), $cols, $title, 'data per '.($at?->format('Y-m-d H:i') ?? '-'),
                $report.'-obat-'.now()->format('Y-m-d-Hi').'.csv');
        }
        $r = PelayananReport::fromRequest($request);
        $rows = match ($report) {
            'pulang' => $r->pulangRows(),
            'diagnosa' => $r->topDiagnoses(100),
            'poli' => $r->rajal()['poli'],
            'klaim' => $this->klaimRows($r->klaim()),
            'belumbayar' => $r->belumBayar(),
        };
        $from = $r->from->toDateString();
        $to = $r->to->toDateString();

        $scope = $from.' s/d '.$to.($report === 'belumbayar' ? ' · Penjamin: '.PelayananReport::PENJAMIN[$r->f['penjamin']] : '');

        return $this->csv($rows, $cols, $title, $scope, 'pelayanan-'.$report.'-'.$from.'-sd-'.$to.'.csv');
    }

    protected static function module(string $key): string
    {
        return in_array($key, self::STOK, true) ? 'stok' : 'bpjs';
    }

    protected function authorizeModule(Request $request, string $key): void
    {
        abort_unless($request->user()->canModule(self::module($key)), 403, 'Peran Anda tidak memiliki akses ke bagian ini.');
    }

    protected function csv(iterable $rows, array $cols, string $title, string $scope, string $file)
    {
        ActivityLog::record('Mengunduh laporan '.$title.' ('.$scope.')');

        return response()->streamDownload(function () use ($rows, $cols, $title, $scope) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [$title.' · '.$scope], ';');
            fputcsv($out, array_values($cols), ';');
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($k) => $row[$k] ?? '', array_keys($cols)), ';');
            }
            fclose($out);
        }, $file, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    protected function klaimRows(array $k): array
    {
        $rows = [];
        foreach (['tanpaDiagnosa' => 'Tanpa diagnosa', 'tanpaSep' => 'Tanpa SEP', 'naikKelas' => 'Naik kelas'] as $key => $label) {
            foreach ($k[$key] as $row) {
                $rows[] = ['masalah' => $label] + $row;
            }
        }

        return $rows;
    }
}
