<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

/** Role "Dashboard BPJS": hanya modul bpjs. Jalankan manual: php artisan db:seed --class=DashboardBpjsRoleSeeder */
class DashboardBpjsRoleSeeder extends Seeder
{
    public const NAME = 'Dashboard BPJS';

    public function run(): void
    {
        Role::updateOrCreate(['name' => self::NAME], ['permissions' => ['bpjs']]);
    }
}
