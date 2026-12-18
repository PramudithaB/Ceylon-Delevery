<?php

namespace Database\Factories;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Customer> */
class CustomerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '07'.fake()->numerify('########'),
            'alt_phone' => null,
            'address' => fake()->streetAddress(),
            'city' => fake()->randomElement(['Colombo', 'Kandy', 'Galle', 'Kurunegala', 'Negombo']),
            'district' => fake()->randomElement(['Colombo', 'Kandy', 'Galle', 'Kurunegala', 'Gampaha']),
            'postal_code' => fake()->numerify('#####'),
        ];
    }
}
