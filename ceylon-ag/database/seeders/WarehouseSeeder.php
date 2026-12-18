<?php

namespace Database\Seeders;

use App\Models\Warehouse;
use Illuminate\Database\Seeder;

class WarehouseSeeder extends Seeder
{
    public function run(): void
    {
        // Address and phone are left for the Admin to fill in.
        Warehouse::firstOrCreate(['code' => 'WH-MAIN'], [
            'name' => 'Main Warehouse',
            'is_active' => true,
        ]);
    }
}
