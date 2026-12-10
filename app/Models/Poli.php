<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Poli extends Model
{
    protected $fillable = ['simrs_code', 'name', 'description', 'active', 'featured', 'sort'];
    protected $casts = ['active' => 'bool', 'featured' => 'bool'];

    /** Alamat halaman poli, misalnya /poliklinik/poli-anak. */
    public function slug(): string
    {
        return \Illuminate\Support\Str::slug($this->name) ?: 'poli-'.$this->id;
    }

    public static function findBySlug(string $slug): ?self
    {
        return static::where('active', true)->get()->first(fn ($p) => $p->slug() === $slug);
    }

    /** Poli yang bukan praktik dokter: judul SEO tetap "{nama} di {kota}". */
    public const NON_DOCTOR = ['fisioterapi', 'rehabilitasi', 'gizi', 'laboratorium', 'radiologi', 'farmasi', 'hemodialisa', 'hemodialisis', 'psikologi', 'imunisasi', 'vaksin', 'mcu', 'medical check'];

    /** Riwayat slug lama -> id (disimpan di settings), supaya URL lama bisa 301 setelah nama poli diganti. */
    public const SLUG_HISTORY = 'poli_slug_history';

    protected static function booted(): void
    {
        static::updating(function (self $p) {
            if (! $p->isDirty('name')) {
                return;
            }
            $old = \Illuminate\Support\Str::slug((string) $p->getOriginal('name'));
            $history = Setting::get(self::SLUG_HISTORY, []);
            unset($history[$p->slug()]);
            if ($old !== '' && $old !== $p->slug()) {
                $history[$old] = $p->id;
            }
            Setting::put(self::SLUG_HISTORY, $history);
        });
    }

    /** Poli aktif dari slug lama (riwayat rename), atau null. */
    public static function findByOldSlug(string $slug): ?self
    {
        $id = Setting::get(self::SLUG_HISTORY, [])[$slug] ?? null;

        return $id ? static::where('active', true)->find($id) : null;
    }

    /** Nama poli tanpa awalan "Poli"/"Poliklinik"/"Klinik"/"Spesialis". */
    public function specialtyName(): string
    {
        return trim(preg_replace('/^((poli(klinik)?|klinik)\s+)?(spesialis\s+)?/i', '', $this->name)) ?: $this->name;
    }

    /** "Dokter Spesialis Anak", "Dokter Umum", "Dokter Gigi"; null untuk poli non-dokter (mis. Fisioterapi). */
    public function doctorLabel(): ?string
    {
        $n = mb_strtolower($this->name);
        foreach (self::NON_DOCTOR as $kw) {
            if (str_contains($n, $kw)) {
                return null;
            }
        }
        $spec = $this->specialtyName();
        if (preg_match('/^umum\b/i', $spec)) {
            return 'Dokter Umum';
        }
        if (preg_match('/^gigi\b/i', $spec)) {
            return 'Dokter Gigi';
        }

        return 'Dokter Spesialis '.$spec;
    }

    /** Judul SEO halaman poli, misalnya "Dokter Spesialis Anak di Sidikalang". */
    public function seoTitle(string $city): string
    {
        return ($this->doctorLabel() ?? $this->name).' di '.$city;
    }

    public function doctors(): HasMany
    {
        return $this->hasMany(Doctor::class);
    }
}
