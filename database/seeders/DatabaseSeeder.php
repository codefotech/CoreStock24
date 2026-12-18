<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * php artisan migrate:fresh --seed      -> base data + demo grocery chain
 * php artisan db:seed --class=BaseSeeder -> base data only (roles, admin, units, reasons)
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            BaseSeeder::class,
            DemoSeeder::class,
        ]);
    }
}
