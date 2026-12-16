<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

/** Role "Dashboard Stok" untuk petugas farmasi: hanya modul stok. Jalankan manual: php artisan db:seed --class=DashboardStokRoleSeeder --force */
class DashboardStokRoleSeeder extends Seeder
{
    public const NAME = 'Dashboard Stok';

    public function run(): void
    {
        Role::updateOrCreate(['name' => self::NAME], ['permissions' => ['stok']]);
    }
}
