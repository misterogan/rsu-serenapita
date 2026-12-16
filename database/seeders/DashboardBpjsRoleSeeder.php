<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Role "Dashboard BPJS": modul bpjs dan stok. Izin lain yang ditambahkan lewat menu Hak akses tidak dihapus.
 * Jalankan manual: php artisan db:seed --class=DashboardBpjsRoleSeeder --force
 */
class DashboardBpjsRoleSeeder extends Seeder
{
    public const NAME = 'Dashboard BPJS';

    public function run(): void
    {
        $role = Role::firstOrNew(['name' => self::NAME]);
        $role->permissions = array_values(array_unique([...($role->permissions ?? []), 'bpjs', 'stok']));
        $role->save();
    }
}
