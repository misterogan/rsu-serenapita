<?php

namespace App\Services\Bpjs;

use App\Models\SimrsKunjungan;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Baca kunjungan, tagihan, dan item harian dari SIMRS lewat koneksi simrs_ro. Hanya SELECT.
 * Jendela sync: pendaftaran dengan tgl_pendaftaran >= $from ATAU admisi yang belum pulang.
 * SQL ditulis portabel (tanpa ILIKE/GREATEST/::date) agar bisa diuji dengan tiruan SQLite.
 */
class SimrsKunjunganRepository extends SimrsBpjsRepository
{
    /** Pendaftaran dalam jendela sync. Placeholder: 1x tanggal awal. */
    protected const WINDOW = <<<'SQL'
        SELECT p.pendaftaran_id FROM pendaftaran_t p
        WHERE p.is_deleted = false
          AND (p.tgl_pendaftaran >= ?
               OR p.pasienadmisi_id IN (SELECT a.pasienadmisi_id FROM pasienadmisi_t a
                                        WHERE a.is_deleted = false AND a.tgl_pulang IS NULL AND a.status_ranap <> 453))
        SQL;

    /**
     * @return array{rows: list<array>, items: list<array>, estimasi: array<int, float>, pulang: array<int, array>, sep: array<int, true>, diag: array<int, array>}
     */
    public function fetchKunjungan(string $from): array
    {
        $db = $this->db();
        $this->prepare($db);
        $w = self::WINDOW;

        $rows = $db->select("SELECT p.pendaftaran_id, p.pasien_id, p.tgl_pendaftaran, p.instalasi_id, i.instalasi_nama,
                p.ruangan_id AS ruangan_daftar_id, rd.ruangan_nama AS ruangan_daftar_nama, p.carabayar_id, cb.carabayar_nama,
                p.pegawai_id AS dokter_id, dk.nama_pegawai AS dokter_nama, p.status_periksa,
                a.pasienadmisi_id, a.tgl_admisi, a.tgl_pulang, a.ruangan_id AS ruangan_ranap_id, rr.ruangan_nama AS ruangan_ranap_nama,
                a.kelaspelayanan_id AS kelas_ranap_id, k.kelaspelayanan_nama AS kelas_ranap_nama,
                a.pegawai_id AS dpjp_id, dp.nama_pegawai AS dpjp_nama, b.klsrawat AS hak_kelas
            FROM pendaftaran_t p
            LEFT JOIN instalasi_m i   ON i.instalasi_id = p.instalasi_id
            LEFT JOIN ruangan_m rd    ON rd.ruangan_id = p.ruangan_id
            LEFT JOIN carabayar_m cb  ON cb.carabayar_id = p.carabayar_id
            LEFT JOIN pegawai_m dk    ON dk.pegawai_id = p.pegawai_id
            LEFT JOIN pasienadmisi_t a ON a.pasienadmisi_id = p.pasienadmisi_id AND a.is_deleted = false AND a.status_ranap <> 453
            LEFT JOIN ruangan_m rr    ON rr.ruangan_id = a.ruangan_id
            LEFT JOIN kelaspelayanan_m k ON k.kelaspelayanan_id = a.kelaspelayanan_id
            LEFT JOIN pegawai_m dp    ON dp.pegawai_id = a.pegawai_id
            LEFT JOIN bpjs_t b        ON b.bpjs_id = a.bpjs_id
            WHERE p.pendaftaran_id IN ($w)", [$from]);

        $pulang = $db->select("SELECT pp.pendaftaran_id, MAX(ck.carakeluar_nama) AS carakeluar_nama,
                MAX(CASE WHEN pp.is_meninggal THEN 1 ELSE 0 END) AS is_meninggal
            FROM pasienpulang_t pp
            LEFT JOIN carakeluar_m ck ON ck.carakeluar_id = pp.carakeluar_id
            WHERE pp.is_deleted = false AND pp.pendaftaran_id IN ($w)
            GROUP BY pp.pendaftaran_id", [$from]);

        $sep = $db->select("SELECT DISTINCT b.pendaftaran_id FROM bpjs_t b WHERE b.is_deleted = false AND b.pendaftaran_id IN ($w)", [$from]);

        $diag = $this->fetchDiagnosa($db, $from, $rows);

        $tindakan = $db->select("SELECT t.pendaftaran_id, 'tindakan' AS jenis, g.groupinacbg_nama AS kelompok, SUM(t.tarif_tindakan) AS jumlah
            FROM tindakanpelayanan_t t
            LEFT JOIN daftartindakan_m dt ON dt.daftartindakan_id = t.daftartindakan_id
            LEFT JOIN groupinacbg_m g ON g.groupinacbg_id = dt.groupinacbg_id
            WHERE t.is_deleted = false AND t.pendaftaran_id IN ($w)
            GROUP BY t.pendaftaran_id, g.groupinacbg_nama", [$from]);
        $obat = $db->select("SELECT t.pendaftaran_id, 'obat' AS jenis, g.groupinacbg_nama AS kelompok, SUM(t.hargajual_oa) AS jumlah
            FROM obatalkespasien_t t
            LEFT JOIN obatalkes_m o ON o.obatalkes_id = t.obatalkes_id
            LEFT JOIN groupinacbg_m g ON g.groupinacbg_id = o.groupinacbg_id
            WHERE t.is_deleted = false AND t.pendaftaran_id IN ($w)
            GROUP BY t.pendaftaran_id, g.groupinacbg_nama", [$from]);

        // Estimasi INA-CBG: sama dengan v1, baris terbaru yang valid per admisi.
        $estimasi = $db->select("SELECT x.pasienadmisi_id, x.total FROM (
                SELECT m.pasienadmisi_id, m.total,
                    ROW_NUMBER() OVER (PARTITION BY m.pasienadmisi_id ORDER BY m.monitorsetdiagnosa_id DESC) AS rn
                FROM monitorsetdiagnosa_t m
                WHERE m.is_deleted = false AND m.total > 0
                  AND m.pasienadmisi_id IN (SELECT p2.pasienadmisi_id FROM pendaftaran_t p2 WHERE p2.pendaftaran_id IN ($w))
            ) x WHERE x.rn = 1", [$from]);

        return [
            'rows' => array_map(fn ($r) => (array) $r, $rows),
            'items' => array_map(fn ($r) => [
                'pendaftaran_id' => (int) $r->pendaftaran_id, 'jenis' => $r->jenis, 'kelompok' => $r->kelompok, 'jumlah' => (float) $r->jumlah,
            ], array_merge($tindakan, $obat)),
            'estimasi' => collect($estimasi)->mapWithKeys(fn ($r) => [(int) $r->pasienadmisi_id => (float) $r->total])->all(),
            'pulang' => collect($pulang)->mapWithKeys(fn ($r) => [(int) $r->pendaftaran_id => [
                'carakeluar_nama' => $r->carakeluar_nama, 'is_meninggal' => (bool) $r->is_meninggal,
            ]])->all(),
            'sep' => collect($sep)->mapWithKeys(fn ($r) => [(int) $r->pendaftaran_id => true])->all(),
            'diag' => $diag,
        ];
    }

    /**
     * Diagnosa utama per pendaftaran, berurutan: koreksi diagnosa, resume medis (khusus rawat inap), morbiditas.
     * Bila satu sumber punya beberapa baris, dipakai baris terbaru yang berisi diagnosa.
     *
     * @return array<int, array{kode: ?string, nama: ?string, sumber: string}>
     */
    protected function fetchDiagnosa(Connection $db, string $from, array $rows): array
    {
        $w = self::WINDOW;
        // Cocok lewat pendaftaran_id atau pasienadmisi_id; dua join biasa lebih cepat daripada satu join dengan OR.
        $match = fn (string $cols, string $source, string $where) => "SELECT p.pendaftaran_id, $cols FROM pendaftaran_t p
                JOIN $source ON x.pendaftaran_id = p.pendaftaran_id WHERE $where AND p.pendaftaran_id IN ($w)
            UNION ALL SELECT p.pendaftaran_id, $cols FROM pendaftaran_t p
                JOIN $source ON x.pasienadmisi_id = p.pasienadmisi_id WHERE $where AND p.pendaftaran_id IN ($w)";

        $koreksi = $db->select('SELECT u.* FROM ('.$match('x.koreksidiagnosa_id AS urut, d.diagnosa_kode AS kode, d.diagnosa_nama AS nama',
            '(koreksidiagnosa_t x JOIN diagnosa_m d ON d.diagnosa_id = x.diagnosa_id)',
            'x.is_deleted = false AND x.kelompokdiagnosa_id = 2').') u ORDER BY u.urut DESC', [$from, $from]);
        $resume = $db->select('SELECT u.* FROM ('.$match('x.resumemedisri_id AS urut, x.diag_utama AS isi', 'resumemedisri_t x',
            'x.is_deleted = false AND x.diag_utama IS NOT NULL').') u ORDER BY u.urut DESC', [$from, $from]);
        $morbiditas = $db->select("SELECT m.pendaftaran_id, m.diagnosa_pasien AS isi FROM pasienmorbiditas_t m
            WHERE m.is_deleted = false AND m.kelompokdiagnosa_id = 2 AND m.diagnosa_pasien IS NOT NULL AND m.pendaftaran_id IN ($w)
            ORDER BY m.pasienmorbiditas_id DESC", [$from]);

        $ranap = [];
        foreach ($rows as $r) {
            if ($r->pasienadmisi_id) {
                $ranap[(int) $r->pendaftaran_id] = true;
            }
        }
        $out = [];
        $add = function (int $pid, ?array $d, string $sumber) use (&$out) {
            if ($d && ! isset($out[$pid])) {
                $out[$pid] = $d + ['sumber' => $sumber];
            }
        };
        foreach ($koreksi as $r) {
            $add((int) $r->pendaftaran_id, self::diagnosa($r->kode, $r->nama), 'koreksi');
        }
        foreach ($resume as $r) {
            if (isset($ranap[(int) $r->pendaftaran_id])) {
                $add((int) $r->pendaftaran_id, self::diagnosaJson($r->isi), 'resume');
            }
        }
        foreach ($morbiditas as $r) {
            $add((int) $r->pendaftaran_id, self::diagnosaJson($r->isi, true), 'morbiditas');
        }

        return $out;
    }

    /** JSON diagnosa: objek, atau array (dipakai elemen pertama). $text: kunci "text" dipakai sebagai nama bila tidak ada kode/nama. */
    public static function diagnosaJson(mixed $json, bool $text = false): ?array
    {
        $v = is_string($json) ? json_decode($json, true) : $json;
        if (is_array($v) && array_is_list($v)) {
            $v = $v[0] ?? null;
        }
        if (! is_array($v)) {
            return null;
        }

        return self::diagnosa($v['kode'] ?? null, $v['nama'] ?? null) ?? ($text ? self::diagnosa(null, $v['text'] ?? null) : null);
    }

    /** Null bila kode dan nama sama-sama kosong. */
    protected static function diagnosa(mixed $kode, mixed $nama): ?array
    {
        $clean = fn ($v) => is_scalar($v) && trim((string) $v) !== '' ? trim((string) $v) : null;
        [$kode, $nama] = [$clean($kode), $clean($nama)];

        return $kode === null && $nama === null ? null : ['kode' => $kode, 'nama' => $nama];
    }

    /** Rekap harian tindakan dan obat/alkes sejak $from (tanggal layanan), dikelompokkan di SQL. */
    public function fetchItemHarian(string $from): array
    {
        $db = $this->db();
        $this->prepare($db);
        $dt = $this->dateOf($db, 't.tgl_tindakan');
        $do = $this->dateOf($db, 't.tglpelayanan');

        $tindakan = $db->select("SELECT $dt AS tanggal, COALESCE(p.carabayar_id, 0) AS carabayar_id, COALESCE(p.instalasi_id, 0) AS instalasi_id,
                'tindakan' AS jenis, t.daftartindakan_id AS item_id, MAX(dt.daftartindakan_nama) AS item_nama, MAX(g.groupinacbg_nama) AS groupinacbg_nama,
                SUM(t.qty_tindakan) AS qty, SUM(t.tarif_tindakan) AS nilai
            FROM tindakanpelayanan_t t
            JOIN pendaftaran_t p ON p.pendaftaran_id = t.pendaftaran_id AND p.is_deleted = false
            LEFT JOIN daftartindakan_m dt ON dt.daftartindakan_id = t.daftartindakan_id
            LEFT JOIN groupinacbg_m g ON g.groupinacbg_id = dt.groupinacbg_id
            WHERE t.is_deleted = false AND t.tgl_tindakan >= ? AND t.daftartindakan_id IS NOT NULL
            GROUP BY $dt, COALESCE(p.carabayar_id, 0), COALESCE(p.instalasi_id, 0), t.daftartindakan_id", [$from]);

        $obat = $db->select("SELECT $do AS tanggal, COALESCE(p.carabayar_id, 0) AS carabayar_id, COALESCE(p.instalasi_id, 0) AS instalasi_id,
                'obat' AS jenis, t.obatalkes_id AS item_id, MAX(o.obatalkes_nama) AS item_nama, MAX(g.groupinacbg_nama) AS groupinacbg_nama,
                SUM(t.qty_oa) AS qty, SUM(t.hargajual_oa) AS nilai
            FROM obatalkespasien_t t
            JOIN pendaftaran_t p ON p.pendaftaran_id = t.pendaftaran_id AND p.is_deleted = false
            LEFT JOIN obatalkes_m o ON o.obatalkes_id = t.obatalkes_id
            LEFT JOIN groupinacbg_m g ON g.groupinacbg_id = o.groupinacbg_id
            WHERE t.is_deleted = false AND t.tglpelayanan >= ? AND t.obatalkes_id IS NOT NULL
            GROUP BY $do, COALESCE(p.carabayar_id, 0), COALESCE(p.instalasi_id, 0), t.obatalkes_id", [$from]);

        return array_map(fn ($r) => [
            'tanggal' => substr((string) $r->tanggal, 0, 10),
            'carabayar_id' => (int) $r->carabayar_id, 'instalasi_id' => (int) $r->instalasi_id,
            'jenis' => $r->jenis, 'item_id' => (int) $r->item_id,
            'item_nama' => $r->item_nama !== null ? mb_substr((string) $r->item_nama, 0, 255) : null,
            'groupinacbg_nama' => $r->groupinacbg_nama !== null ? mb_substr((string) $r->groupinacbg_nama, 0, 120) : null,
            'qty' => round((float) $r->qty, 2), 'nilai' => round((float) $r->nilai, 2),
        ], array_merge($tindakan, $obat));
    }

    /**
     * Pembayaran kasir sejak $from (tgl_pembayaran), tanpa yang batal (is_deleted). Dasar: menu Kasir > Informasi Pasien Sudah Bayar.
     *
     * @return list<array> baris simrs_pembayaran tanpa synced_at
     */
    public function fetchPembayaran(string $from): array
    {
        $db = $this->db();
        $this->prepare($db);
        $rows = $db->select('SELECT b.pembayaranpelayanan_id, b.no_pembayaran, b.tgl_pembayaran, b.pendaftaran_id, b.penjualanresep_id,
                b.carabayar_id, cb.carabayar_nama, b.penjamin_id, b.total_biayatindakan, b.total_biayaoa, b.total_discount, b.total_subsidiasuransi,
                p.pasienadmisi_id, p.instalasi_id, i.instalasi_nama
            FROM pembayaranpelayanan_t b
            LEFT JOIN pendaftaran_t p ON p.pendaftaran_id = b.pendaftaran_id
            LEFT JOIN instalasi_m i   ON i.instalasi_id = p.instalasi_id
            LEFT JOIN carabayar_m cb  ON cb.carabayar_id = b.carabayar_id
            WHERE b.is_deleted = false AND b.tgl_pembayaran >= ?', [$from]);
        $int = fn ($v) => $v !== null && $v !== '' ? (int) $v : null;
        $cut = fn ($v, int $n) => $v !== null && $v !== '' ? mb_substr((string) $v, 0, $n) : null;

        return array_map(function ($r) use ($int, $cut) {
            [$instId, $inst] = match (true) {
                $int($r->pendaftaran_id) === null => [null, 'Farmasi'],
                (bool) $int($r->pasienadmisi_id) => [SimrsKunjungan::RI, 'Rawat Inap'],
                default => [$int($r->instalasi_id), $cut($r->instalasi_nama, 100)],
            };

            return [
                'pembayaranpelayanan_id' => (int) $r->pembayaranpelayanan_id,
                'no_pembayaran' => $cut($r->no_pembayaran, 60),
                'tgl_pembayaran' => Carbon::parse($r->tgl_pembayaran)->toDateTimeString(),
                'pendaftaran_id' => $int($r->pendaftaran_id),
                'penjualanresep_id' => $int($r->penjualanresep_id),
                'carabayar_id' => $int($r->carabayar_id),
                'carabayar_nama' => $cut($r->carabayar_nama, 100),
                'penjamin_id' => $int($r->penjamin_id),
                'total_biayatindakan' => round((float) $r->total_biayatindakan, 2),
                'total_biayaoa' => round((float) $r->total_biayaoa, 2),
                'total_discount' => round((float) $r->total_discount, 2),
                'total_subsidiasuransi' => round((float) $r->total_subsidiasuransi, 2),
                'instalasi_akhir_id' => $instId,
                'instalasi_akhir' => $inst,
            ];
        }, $rows);
    }

    /** Jumlah tempat tidur aktif dan tidak dihapus. Null bila tabel/kolom tidak bisa dibaca (BOR lalu ditampilkan "—"). */
    public function tempatTidur(): ?int
    {
        try {
            $db = $this->db();
            $this->prepare($db);
            $r = $db->selectOne('SELECT COUNT(*) AS n FROM kamartempattidur_m WHERE is_active = true AND is_deleted = false');

            return $r ? (int) $r->n : null;
        } catch (Throwable) {
            return null;
        }
    }

    protected function dateOf(Connection $db, string $col): string
    {
        return $db->getDriverName() === 'pgsql' ? "($col)::date" : "date($col)";
    }
}
