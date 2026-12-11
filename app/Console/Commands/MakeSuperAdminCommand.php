<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** Satu-satunya cara membuat akun super_admin (hanya bisa mereset kata sandi pengguna lain). */
class MakeSuperAdminCommand extends Command
{
    protected $signature = 'user:make-super-admin {email : Email akun super_admin}';
    protected $description = 'Membuat akun super_admin (atau menjadikan akun yang ada sebagai super_admin)';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        if (Validator::make(['email' => $email], ['email' => 'required|email|max:150'])->fails()) {
            $this->error('Email tidak valid.');

            return self::FAILURE;
        }

        $role = Role::firstOrCreate(['name' => Role::SUPER_ADMIN], ['permissions' => [Role::RESET_PASSWORD]]);
        if (! $role->isSuperAdmin()) {
            $this->error('Peran "'.Role::SUPER_ADMIN.'" ada tetapi tidak memiliki hak reset kata sandi. Jalankan migrasi terlebih dahulu.');

            return self::FAILURE;
        }

        $user = User::where('email', $email)->first();
        if ($user && ! $this->confirm("Akun {$email} sudah ada (peran: ".($user->role?->name ?? '-').'). Jadikan super_admin? Semua hak aksesnya yang lain akan hilang.')) {
            return self::FAILURE;
        }
        $name = $user?->name ?? $this->ask('Nama', Str::headline(Str::before($email, '@')));

        $password = (string) $this->secret('Kata sandi (min. 8 karakter)');
        $confirm = (string) $this->secret('Ulangi kata sandi');
        $v = Validator::make(['password' => $password, 'password_confirmation' => $confirm], ['password' => 'required|string|min:8|confirmed']);
        if ($v->fails()) {
            $this->error($v->errors()->first('password'));

            return self::FAILURE;
        }

        $user ??= new User(['email' => $email]);
        $user->forceFill([
            'name' => $name, 'password' => Hash::make($password), 'role_id' => $role->id,
            'is_active' => true, 'must_change_password' => false, 'remember_token' => null,
        ])->save();

        $this->info("Akun super_admin {$email} siap dipakai.");

        return self::SUCCESS;
    }
}
