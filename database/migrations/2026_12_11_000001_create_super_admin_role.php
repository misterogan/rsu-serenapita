<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Peran super_admin: hanya bisa mereset kata sandi pengguna lain.
 * Akunnya dibuat lewat `php artisan user:make-super-admin {email}`, tidak dari backoffice.
 */
return new class extends Migration
{
    public function up(): void
    {
        $perms = json_encode(['users:reset-password']);
        $role = DB::table('roles')->where('name', 'super_admin')->first();
        if ($role) {
            DB::table('roles')->where('id', $role->id)->update(['permissions' => $perms, 'updated_at' => now()]);
        } else {
            DB::table('roles')->insert(['name' => 'super_admin', 'permissions' => $perms, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        $id = DB::table('roles')->where('name', 'super_admin')->value('id');
        if ($id) {
            DB::table('users')->where('role_id', $id)->update(['role_id' => null, 'is_active' => false]);
            DB::table('roles')->where('id', $id)->delete();
        }
    }
};
