<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Safe to run more than once: each seeder only adds what is missing.
     */
    public function run(): void
    {
        $this->call([
            AdminUserSeeder::class,
            WarehouseSeeder::class,
            ProductSeeder::class,
        ]);
    }
}
