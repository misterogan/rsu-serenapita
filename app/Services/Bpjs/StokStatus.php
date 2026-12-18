<?php

namespace App\Services\Bpjs;

/** Rumus stok obat/alkes: pemakaian per hari, sisa hari, status, tindak lanjut, dan saran jumlah. Ambang di config serenapita.stok; stok minimal dari view SIMRS. */
class StokStatus
{
    public const HABIS = 'habis';
    public const MINIMAL = 'minimal';
    public const KRITIS = 'kritis';
    public const WASPADA = 'waspada';
    public const AMAN = 'aman';
    public const DIAM = 'diam';

    /** Urutan = prioritas status. */
    public const LABELS = [self::HABIS => 'Habis', self::MINIMAL => 'Di bawah minimal', self::KRITIS => 'Kritis', self::WASPADA => 'Waspada',
        self::AMAN => 'Aman', self::DIAM => 'Tidak bergerak'];
    public const COLORS = [self::HABIS => '#991b1b', self::MINIMAL => '#c2410c', self::KRITIS => '#ef4444', self::WASPADA => '#f59e0b',
        self::AMAN => '#16a34a', self::DIAM => '#94a3b8'];

    public const MUTASI = 'bisa mutasi';
    public const PENGADAAN = 'perlu pengadaan';

    /**
     * Status dari stok tersedia (stok total − dipesan, angka view SIMRS) dan pemakaian sekian hari.
     * Prioritas: Habis → Di bawah minimal → Kritis → Waspada → Aman → Tidak bergerak.
     *
     * @return array{per_hari: float, sisa_hari: ?float, status: string}
     */
    public static function evaluate(float $tersedia, float $pakai, float $minStok = 0): array
    {
        $perHari = max(0.0, $pakai) / (int) config('serenapita.stok.pemakaian_hari');
        $sisa = $perHari > 0 ? max(0.0, $tersedia) / $perHari : null;
        $status = match (true) {
            $perHari > 0 && $tersedia <= 0 => self::HABIS,
            $minStok > 0 && $tersedia < $minStok => self::MINIMAL,
            $sisa === null => self::DIAM,
            $sisa < config('serenapita.stok.kritis_hari') => self::KRITIS,
            $sisa < config('serenapita.stok.waspada_hari') => self::WASPADA,
            default => self::AMAN,
        };

        return ['per_hari' => $perHari, 'sisa_hari' => $sisa, 'status' => $status];
    }

    /**
     * Hanya untuk Farmasi Central yang habis/di bawah minimal/kritis: cukupkah stok TERSEDIA Gudang untuk pemakaian sebanyak
     * ambang kritis (dan untuk menutup kekurangan dari stok minimal)?
     */
    public static function tindakan(int $ruanganId, string $status, float $perHari, float $gudangTersedia, float $kurangMinimal = 0): ?string
    {
        if ($ruanganId !== (int) config('serenapita.stok.ruangan_central') || ! in_array($status, [self::HABIS, self::MINIMAL, self::KRITIS], true)) {
            return null;
        }
        $butuh = max($perHari * config('serenapita.stok.kritis_hari'), $kurangMinimal);

        return $gudangTersedia > 0 && round($gudangTersedia, 2) >= round($butuh, 2) ? self::MUTASI : self::PENGADAAN;
    }

    /** Saran kasar: kebutuhan beberapa hari ke depan (minimal sebesar stok minimal) dikurangi stok tersedia Farmasi Central + Gudang, dibulatkan ke atas. */
    public static function saran(float $perHari, float $tersediaTotal, float $minStok = 0): int
    {
        return (int) max(0, ceil(round(max($perHari * config('serenapita.stok.saran_hari'), $minStok) - $tersediaTotal, 2)));
    }
}
