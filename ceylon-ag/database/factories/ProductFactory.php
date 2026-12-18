<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Test Product '.fake()->unique()->numberBetween(1, 99999),
            'sku' => 'TST-'.fake()->unique()->numerify('#####'),
            'size' => '100 ml',
            'price' => '1000.00',
            'is_active' => true,
        ];
    }
}
