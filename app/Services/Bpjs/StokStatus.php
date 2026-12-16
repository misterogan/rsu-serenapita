<?php

namespace App\Services\Bpjs;

/** Rumus stok obat/alkes: pemakaian per hari, sisa hari, status, tindak lanjut, dan saran jumlah. Ambang di config serenapita.stok. */
class StokStatus
{
    public const HABIS = 'habis';
    public const KRITIS = 'kritis';
    public const WASPADA = 'waspada';
    public const AMAN = 'aman';
    public const DIAM = 'diam';

    public const LABELS = [self::HABIS => 'Habis', self::KRITIS => 'Kritis', self::WASPADA => 'Waspada', self::AMAN => 'Aman', self::DIAM => 'Tidak bergerak'];
    public const COLORS = [self::HABIS => '#991b1b', self::KRITIS => '#ef4444', self::WASPADA => '#f59e0b', self::AMAN => '#16a34a', self::DIAM => '#94a3b8'];

    public const MUTASI = 'bisa mutasi';
    public const PENGADAAN = 'perlu pengadaan';

    /**
     * @return array{per_hari: float, sisa_hari: ?float, status: ?string} status null = stok kosong dan tidak dipakai (tidak perlu ditampilkan)
     */
    public static function evaluate(float $stok, float $pakai): array
    {
        $perHari = max(0.0, $pakai) / (int) config('serenapita.stok.pemakaian_hari');
        if ($perHari <= 0) {
            return ['per_hari' => 0.0, 'sisa_hari' => null, 'status' => $stok > 0 ? self::DIAM : null];
        }
        $sisa = max(0.0, $stok) / $perHari;
        $status = match (true) {
            $stok <= 0 => self::HABIS,
            $sisa < config('serenapita.stok.kritis_hari') => self::KRITIS,
            $sisa < config('serenapita.stok.waspada_hari') => self::WASPADA,
            default => self::AMAN,
        };

        return ['per_hari' => $perHari, 'sisa_hari' => $sisa, 'status' => $status];
    }

    /** Hanya untuk Farmasi Central yang habis/kritis: cukupkah stok Gudang untuk pemakaian sebanyak ambang kritis? */
    public static function tindakan(int $ruanganId, string $status, float $perHari, float $stokGudang): ?string
    {
        if ($ruanganId !== (int) config('serenapita.stok.ruangan_central') || ! in_array($status, [self::HABIS, self::KRITIS], true)) {
            return null;
        }

        return round($stokGudang, 2) >= round($perHari * config('serenapita.stok.kritis_hari'), 2) ? self::MUTASI : self::PENGADAAN;
    }

    /** Saran kasar: kebutuhan beberapa hari ke depan dikurangi stok Farmasi Central + Gudang, dibulatkan ke atas. */
    public static function saran(float $perHari, float $stokTotal): int
    {
        return (int) max(0, ceil(round($perHari * config('serenapita.stok.saran_hari') - $stokTotal, 2)));
    }
}
