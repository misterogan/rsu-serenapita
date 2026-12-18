<?php

namespace App\Services\Bpjs;

use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;

/**
 * Baca stok obat/alkes dari SIMRS (hanya SELECT).
 * Daftar dan angka stok (total, dipesan, tersedia, min, maks, harga) diambil APA ADANYA dari view infostokobatalkes_v,
 * yang juga dipakai layar Informasi Stok SIMRS; view itu sudah menyaring obat aktif dan menghitung stok dipesan.
 * Jangan menambah filter atau menghitung saldo sendiri di sini, agar angka tetap sama dengan layar SIMRS.
 * Pemakaian dan batch dari stokobatalkes_t SENGAJA tanpa filter is_deleted/is_active: batch induk menjadi is_active = false
 * setelah dipakai, sehingga penyaringan membuat saldo minus. Jangan memakai stokobatalkes_r.qty_sisa (rekap usang).
 */
class SimrsStokRepository extends SimrsBpjsRepository
{
    protected const SALDO = 'SUM(COALESCE(s.qtystok_in, 0) - COALESCE(s.qtystok_out, 0))';

    /** @return array{stok: list<array>, pakai: list<array>, batch: list<array>} */
    public function fetchStok(Carbon $pakaiSejak): array
    {
        $db = $this->db();
        $this->prepare($db);

        // LEFT JOIN hanya menambah atribut (VEN, high alert, narkotika); tidak boleh mengurangi baris view.
        // PERHATIAN: CAST ke TEXT WAJIB di KEDUA sisi. obatalkes_m.ven bertipe INTEGER di PostgreSQL SIMRS;
        // cast satu sisi gagal "operator does not exist: text = integer". Test SQLite TIDAK menangkap ini
        // (SQLite longgar soal tipe), jadi jangan hapus cast mana pun.
        $stok = $this->rows($db, 'SELECT v.ruangan_id, v.ruangan_nama, v.obatalkes_id, v.obatalkes_kode, v.obatalkes_nama, v.jenisobatalkes_nama,
                v.satuankecil_nama, v.qty_stok, v.qty_dipesan, v.qty_tersedia, v.min_stok, v.max_stok, v.harganetto_ygdipakai,
                l.lookup_name AS ven, o.is_highalert, o.is_narcotic
            FROM infostokobatalkes_v v
            LEFT JOIN obatalkes_m o ON o.obatalkes_id = v.obatalkes_id
            LEFT JOIN lookup_m l ON CAST(l.lookup_id AS TEXT) = CAST(o.ven AS TEXT)');

        $pakai = $this->rows($db, 'SELECT s.ruangan_id, s.obatalkes_id, SUM(COALESCE(s.qtystok_out, 0)) AS pakai
            FROM stokobatalkes_t s
            WHERE s.tglstok_out >= ?
            GROUP BY s.ruangan_id, s.obatalkes_id', [$pakaiSejak->toDateTimeString()]);

        $batch = $this->rows($db, 'SELECT x.ruangan_id, x.obatalkes_id, o.obatalkes_nama, x.nobatch, x.tglkadaluarsa, x.sisa
            FROM (
                SELECT s.ruangan_id, s.obatalkes_id, s.nobatch, s.tglkadaluarsa, '.self::SALDO.' AS sisa
                FROM stokobatalkes_t s
                WHERE s.ruangan_id IS NOT NULL AND s.tglkadaluarsa IS NOT NULL
                GROUP BY s.ruangan_id, s.obatalkes_id, s.nobatch, s.tglkadaluarsa
                HAVING '.self::SALDO.' > 0
            ) x
            JOIN obatalkes_m o ON o.obatalkes_id = x.obatalkes_id
            WHERE COALESCE(o.is_deleted, false) = false');

        return ['stok' => $stok, 'pakai' => $pakai, 'batch' => $batch];
    }

    /** Baca SEMUA baris lewat cursor (tanpa LIMIT/chunk), agar hasil tidak terpotong berapa pun jumlah barisnya. */
    protected function rows(Connection $db, string $sql, array $bindings = []): array
    {
        $out = [];
        foreach ($db->cursor($sql, $bindings) as $r) {
            $out[] = (array) $r;
        }

        return $out;
    }
}
