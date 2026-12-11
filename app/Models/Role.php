<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model
{
    public const ADMIN = 'Administrator';

    /** Hak akses Dasbor manajemen. Peran dengan hak ini hanya bisa membuka dasbor, bukan menu konten. */
    public const MG_OPS = 'management:ops';
    public const MG_FINANCE = 'management:finance';

    /** Hak mengubah modul Closing akuntansi (pemetaan akun, jurnal penyesuaian, kunci). Melihat cukup MG_FINANCE. */
    public const MG_CLOSING = 'management:closing';

    /** Peran khusus: satu-satunya kemampuannya mereset kata sandi pengguna lain. Dibuat hanya lewat artisan. */
    public const SUPER_ADMIN = 'super_admin';
    public const RESET_PASSWORD = 'users:reset-password';
    public const RESET_MODULE = 'password-reset';

    protected $fillable = ['name', 'permissions'];
    protected $casts = ['permissions' => 'array'];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function allows(string $module): bool
    {
        if ($this->isSuperAdmin()) {
            return $module === self::RESET_MODULE;
        }
        if ($module === self::RESET_MODULE) {
            return false;
        }
        if ($module === 'management') {
            return $this->isExecutive();
        }
        if ($this->isExecutive()) {
            return false;
        }

        return $this->name === self::ADMIN || in_array($module, $this->permissions ?? [], true);
    }

    /** Peran manajemen (Komisaris, Direktur, Akunting): hanya Dasbor manajemen, tidak terlihat oleh pengelola konten. */
    public function isExecutive(): bool
    {
        return (bool) array_intersect([self::MG_OPS, self::MG_FINANCE, self::MG_CLOSING], $this->permissions ?? []);
    }

    public function isSuperAdmin(): bool
    {
        return in_array(self::RESET_PASSWORD, $this->permissions ?? [], true);
    }

    /** Peran yang tidak boleh terlihat/diubah dari menu Pengguna dan Hak akses. */
    public function isHidden(): bool
    {
        return $this->isExecutive() || $this->isSuperAdmin();
    }

    /** Bagian dasbor yang boleh dilihat: "ops" (operasional) atau "finance" (keuangan). */
    public function canSee(string $scope): bool
    {
        return in_array($scope === 'finance' ? self::MG_FINANCE : self::MG_OPS, $this->permissions ?? [], true);
    }

    public function canEditClosing(): bool
    {
        return in_array(self::MG_CLOSING, $this->permissions ?? [], true);
    }

    /** @return int[] */
    public static function executiveIds(): array
    {
        return static::all()->filter->isExecutive()->pluck('id')->all();
    }

    /** @return int[] */
    public static function hiddenIds(): array
    {
        return static::all()->filter->isHidden()->pluck('id')->all();
    }
}
