<?php

namespace App\Services\Bpjs;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/**
 * Baca data pasien BPJS rawat inap dari SIMRS db_serenapita (PostgreSQL) lewat koneksi simrs_ro.
 * Hanya SELECT. Semua angka dihitung dengan agregasi per pendaftaran (GROUP BY), bukan query per baris.
 */
class SimrsBpjsRepository
{
    public const CONNECTION = 'simrs_ro';

    /** Pasien BPJS rawat inap yang masih dirawat (sesuai brief). */
    protected const ACTIVE = <<<'SQL'
        FROM pasienadmisi_t a
        JOIN pendaftaran_t p ON p.pasienadmisi_id = a.pasienadmisi_id
        JOIN pasien_m ps     ON ps.pasien_id = a.pasien_id
        LEFT JOIN kelaspelayanan_m k ON k.kelaspelayanan_id = a.kelaspelayanan_id
        LEFT JOIN ruangan_m r        ON r.ruangan_id = a.ruangan_id
        LEFT JOIN pegawai_m d        ON d.pegawai_id = a.pegawai_id
        LEFT JOIN bpjs_t b           ON b.bpjs_id = a.bpjs_id
        WHERE a.is_deleted = false
          AND a.tgl_pulang IS NULL
          AND a.status_ranap <> 453
          AND a.carabayar_id = 6
        SQL;

    public function configured(): bool
    {
        return (string) config('database.connections.'.self::CONNECTION.'.host') !== '';
    }

    /**
     * @return array{patients: list<array>, items: list<array{pendaftaran_id:int, jenis:string, kelompok:?string, jumlah:float}>, estimasi: array<int, float>}
     */
    public function fetch(): array
    {
        $db = $this->db();
        $this->prepare($db);

        $patients = $db->select('SELECT p.pendaftaran_id, a.pasienadmisi_id, ps.no_rekam_medik, ps.nama_pasien, r.ruangan_nama,
                a.kelaspelayanan_id, k.kelaspelayanan_nama, b.klsrawat, d.nama_pegawai, a.tgl_admisi '.self::ACTIVE);

        $activeIds = 'SELECT p.pendaftaran_id '.self::ACTIVE;
        $tindakan = $db->select("SELECT t.pendaftaran_id, 'tindakan' AS jenis, g.groupinacbg_nama AS kelompok, SUM(t.tarif_tindakan) AS jumlah
            FROM tindakanpelayanan_t t
            LEFT JOIN daftartindakan_m dt ON dt.daftartindakan_id = t.daftartindakan_id
            LEFT JOIN groupinacbg_m g ON g.groupinacbg_id = dt.groupinacbg_id
            WHERE t.is_deleted = false AND t.pendaftaran_id IN ($activeIds)
            GROUP BY t.pendaftaran_id, g.groupinacbg_nama");
        $obat = $db->select("SELECT t.pendaftaran_id, 'obat' AS jenis, g.groupinacbg_nama AS kelompok, SUM(t.hargajual_oa) AS jumlah
            FROM obatalkespasien_t t
            LEFT JOIN obatalkes_m o ON o.obatalkes_id = t.obatalkes_id
            LEFT JOIN groupinacbg_m g ON g.groupinacbg_id = o.groupinacbg_id
            WHERE t.is_deleted = false AND t.pendaftaran_id IN ($activeIds)
            GROUP BY t.pendaftaran_id, g.groupinacbg_nama");
        // Estimasi INA-CBG: baris terbaru (monitorsetdiagnosa_id terbesar) per admisi yang valid.
        $estimasi = $db->select('SELECT x.pasienadmisi_id, x.total FROM (
                SELECT m.pasienadmisi_id, m.total,
                    ROW_NUMBER() OVER (PARTITION BY m.pasienadmisi_id ORDER BY m.monitorsetdiagnosa_id DESC) AS rn
                FROM monitorsetdiagnosa_t m
                WHERE m.is_deleted = false AND m.total > 0 AND m.pasienadmisi_id IN (SELECT a.pasienadmisi_id '.self::ACTIVE.')
            ) x WHERE x.rn = 1');

        $items = array_map(fn ($r) => [
            'pendaftaran_id' => (int) $r->pendaftaran_id, 'jenis' => $r->jenis, 'kelompok' => $r->kelompok, 'jumlah' => (float) $r->jumlah,
        ], array_merge($tindakan, $obat));

        return [
            'patients' => array_map(fn ($r) => (array) $r, $patients),
            'items' => $items,
            'estimasi' => collect($estimasi)->mapWithKeys(fn ($r) => [(int) $r->pasienadmisi_id => (float) $r->total])->all(),
        ];
    }

    /** Pengaman tambahan selain user read-only di sisi SIMRS. */
    protected function prepare(Connection $db): void
    {
        $db->unprepared('SET default_transaction_read_only = on');
        $db->unprepared("SET statement_timeout = '30s'");
    }

    protected function db(): Connection
    {
        return DB::connection(self::CONNECTION);
    }
}
