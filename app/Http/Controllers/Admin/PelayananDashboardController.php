<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Services\Bpjs\PelayananReport;
use Illuminate\Http\Request;

/** Dasbor Pelayanan & Biaya Pasien. Semua angka dari tabel lokal (diisi simrs:sync-kunjungan); tidak ada query ke SIMRS. */
class PelayananDashboardController extends Controller
{
    public const TABS = [
        'ringkasan' => 'Ringkasan', 'pulang' => 'Pasien Pulang', 'biaya' => 'Biaya',
        'rajal' => 'Rawat Jalan & IGD', 'tier' => 'Monitoring Tier', 'klaim' => 'Kelengkapan Klaim',
    ];

    /** Kolom CSV per laporan: [judul, kolom => label]. */
    public const EXPORTS = [
        'pulang' => ['Pasien pulang rawat inap', ['pendaftaran_id' => 'ID pendaftaran', 'tgl_pulang' => 'Tanggal pulang', 'ruangan_ranap_nama' => 'Ruangan',
            'kelas_ranap_nama' => 'Kelas', 'dpjp_nama' => 'DPJP', 'diag_kode' => 'Kode diagnosa', 'diag_nama' => 'Diagnosa', 'lama_rawat_hari' => 'Lama rawat (hari)',
            'total' => 'Tagihan', 'status_tier' => 'Status', 'carabayar_nama' => 'Penjamin', 'carakeluar_nama' => 'Cara keluar']],
        'diagnosa' => ['Top diagnosa utama pasien pulang', ['kode' => 'Kode', 'nama' => 'Diagnosa', 'jumlah' => 'Jumlah', 'rata_tagihan' => 'Rata-rata tagihan', 'rata_lama' => 'Rata-rata lama rawat']],
        'poli' => ['Kunjungan rawat jalan & IGD per poli', ['poli' => 'Poli/ruangan', 'kunjungan' => 'Kunjungan', 'median' => 'Median tagihan', 'p90' => 'P90 tagihan']],
        'klaim' => ['Kelengkapan data klaim BPJS', ['masalah' => 'Masalah', 'pendaftaran_id' => 'ID pendaftaran', 'ruangan_ranap_nama' => 'Ruangan',
            'kelas_ranap_nama' => 'Kelas', 'hak_kelas' => 'Hak kelas', 'tgl_pulang' => 'Tanggal pulang']],
    ];

    public function index(Request $request)
    {
        $r = PelayananReport::fromRequest($request);

        return view('admin.bpjs.pelayanan', [
            'r' => $r, 'q' => $r->query(), 'tabs' => self::TABS, 'options' => PelayananReport::options(),
            'isAdmin' => BpjsTierController::isAdmin($request->user()),
        ] + PelayananReport::freshness());
    }

    /** Isi satu tab (HTML), dimuat lewat JavaScript saat tab dibuka. */
    public function section(Request $request, string $tab)
    {
        abort_unless(isset(self::TABS[$tab]), 404);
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
        [$title, $cols] = self::EXPORTS[$report];
        $r = PelayananReport::fromRequest($request);
        $rows = match ($report) {
            'pulang' => $r->pulangRows(),
            'diagnosa' => $r->topDiagnoses(100),
            'poli' => $r->rajal()['poli'],
            'klaim' => $this->klaimRows($r->klaim()),
        };
        $from = $r->from->toDateString();
        $to = $r->to->toDateString();
        ActivityLog::record('Mengunduh laporan '.$title.' ('.$from.' s/d '.$to.')');

        return response()->streamDownload(function () use ($rows, $cols, $title, $from, $to) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [$title.' · '.$from.' s/d '.$to], ';');
            fputcsv($out, array_values($cols), ';');
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($k) => $row[$k] ?? '', array_keys($cols)), ';');
            }
            fclose($out);
        }, 'pelayanan-'.$report.'-'.$from.'-sd-'.$to.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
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
