<?php

namespace App\Services\Bpjs;

use Illuminate\Support\Carbon;

/**
 * Baca saldo stok obat/alkes dari SIMRS (hanya SELECT), rumus sama dengan view infostokobatalkes_v.
 * stokobatalkes_t SENGAJA tidak disaring is_deleted/is_active: batch induk menjadi is_active = false setelah dipakai,
 * sehingga penyaringan membuat saldo minus. Jangan memakai stokobatalkes_r.qty_sisa (rekap usang).
 */
class SimrsStokRepository extends SimrsBpjsRepository
{
    protected const SALDO = 'SUM(COALESCE(s.qtystok_in, 0) - COALESCE(s.qtystok_out, 0))';

    /** @return array{stok: list<array>, batch: list<array>} */
    public function fetchStok(Carbon $pakaiSejak): array
    {
        $db = $this->db();
        $this->prepare($db);

        $stok = $db->select('SELECT x.ruangan_id, r.ruangan_nama, x.obatalkes_id, o.obatalkes_kode, o.obatalkes_nama,
                j.jenisobatalkes_nama, u.satuanunit_nama, o.minimalstok, o.is_highalert, o.is_narcotic, x.stok, x.pakai
            FROM (
                SELECT s.ruangan_id, s.obatalkes_id, '.self::SALDO.' AS stok,
                    SUM(CASE WHEN s.tglstok_out >= ? THEN COALESCE(s.qtystok_out, 0) ELSE 0 END) AS pakai
                FROM stokobatalkes_t s
                WHERE s.ruangan_id IS NOT NULL
                GROUP BY s.ruangan_id, s.obatalkes_id
            ) x
            JOIN obatalkes_m o ON o.obatalkes_id = x.obatalkes_id
            LEFT JOIN ruangan_m r ON r.ruangan_id = x.ruangan_id
            LEFT JOIN jenisobatalkes_m j ON j.jenisobatalkes_id = o.jenisobatalkes_id
            LEFT JOIN satuanunit_m u ON u.satuanunit_id = o.satuankecil_id
            WHERE COALESCE(o.is_deleted, false) = false', [$pakaiSejak->toDateTimeString()]);

        $batch = $db->select('SELECT x.ruangan_id, x.obatalkes_id, o.obatalkes_nama, x.nobatch, x.tglkadaluarsa, x.sisa
            FROM (
                SELECT s.ruangan_id, s.obatalkes_id, s.nobatch, s.tglkadaluarsa, '.self::SALDO.' AS sisa
                FROM stokobatalkes_t s
                WHERE s.ruangan_id IS NOT NULL AND s.tglkadaluarsa IS NOT NULL
                GROUP BY s.ruangan_id, s.obatalkes_id, s.nobatch, s.tglkadaluarsa
                HAVING '.self::SALDO.' > 0
            ) x
            JOIN obatalkes_m o ON o.obatalkes_id = x.obatalkes_id
            WHERE COALESCE(o.is_deleted, false) = false');

        return ['stok' => array_map(fn ($r) => (array) $r, $stok), 'batch' => array_map(fn ($r) => (array) $r, $batch)];
    }
}
