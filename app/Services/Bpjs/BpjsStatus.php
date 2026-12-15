<?php

namespace App\Services\Bpjs;

use Illuminate\Support\Carbon;

/** Aturan status tagihan pasien BPJS (sesuai brief). Murni perhitungan, tanpa database. */
class BpjsStatus
{
    public const INACBG_KUNING = 75.0;
    public const INACBG_MERAH = 100.0;
    public const PERLU_CEK_HARI = 30;

    /**
     * Prioritas: estimasi INA-CBG, lalu tier per kelas, lalu tanpa pembanding (abu-abu).
     *
     * @return array{pembanding: ?string, persen: ?float, status: string}
     */
    public static function evaluate(float $total, ?float $estimasi, ?float $waspada, ?float $batas): array
    {
        if ($estimasi !== null && $estimasi > 0) {
            $persen = round($total / $estimasi * 100, 2);
            $status = $persen >= self::INACBG_MERAH ? 'merah' : ($persen >= self::INACBG_KUNING ? 'kuning' : 'hijau');

            return ['pembanding' => 'inacbg', 'persen' => $persen, 'status' => $status];
        }
        if ($batas !== null && $batas > 0) {
            $status = $total >= $batas ? 'merah' : ($waspada !== null && $waspada > 0 && $total >= $waspada ? 'kuning' : 'hijau');

            return ['pembanding' => 'tier', 'persen' => round($total / $batas * 100, 2), 'status' => $status];
        }

        return ['pembanding' => null, 'persen' => null, 'status' => 'abu'];
    }

    /** Inisial nama pasien (tanpa sapaan seperti TN/NY/AN/BY), maksimal 4 huruf: "Budi Santoso" => "B.S." */
    public static function initials(?string $name): string
    {
        $words = preg_split('/[\s,]+/', mb_strtoupper(trim((string) $name)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_filter($words, fn ($w) => ! in_array(rtrim($w, '.'), ['TN', 'NY', 'NN', 'AN', 'BY', 'SDR', 'SDRI', 'NONA', 'BAYI', 'NYONYA', 'TUAN'], true));
        $letters = array_filter(array_map(fn ($w) => preg_replace('/[^\p{L}]/u', '', mb_substr(preg_replace('/^[^\p{L}]+/u', '', $w), 0, 1)), $words));

        return $letters ? implode('.', array_slice($letters, 0, 4)).'.' : '-';
    }

    /** Lama rawat dalam hari kalender sejak tanggal admisi. */
    public static function lamaRawat(?Carbon $admisi, Carbon $now): int
    {
        return $admisi ? max(0, (int) $admisi->copy()->startOfDay()->diffInDays($now->copy()->startOfDay())) : 0;
    }

    public static function perluCek(int $lamaRawat): bool
    {
        return $lamaRawat > self::PERLU_CEK_HARI;
    }
}
