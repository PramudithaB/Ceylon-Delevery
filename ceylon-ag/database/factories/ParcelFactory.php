<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Models\Customer;
use App\Models\Parcel;
use App\Models\User;
use App\Services\TrackingNumberGenerator;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Parcel> */
class ParcelFactory extends Factory
{
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'recipient_name' => fn (array $a) => Customer::find($a['customer_id'])->name,
            'recipient_phone' => fn (array $a) => Customer::find($a['customer_id'])->phone,
            'delivery_address' => fn (array $a) => Customer::find($a['customer_id'])->address,
            'city' => fn (array $a) => Customer::find($a['customer_id'])->city,
            'district' => fn (array $a) => Customer::find($a['customer_id'])->district,
            'subtotal' => '1890.00',
            'delivery_fee' => '350.00',
            'discount' => '0.00',
            'total_amount' => '2240.00',
            'payment_method' => PaymentMethod::Cod,
            'cod_amount' => '2240.00',
            'created_by' => User::factory()->admin(),
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Parcel $parcel): void {
            if (! $parcel->tracking_number) {
                $parcel->tracking_number = app(TrackingNumberGenerator::class)->generate();
            }

            $parcel->barcode ??= $parcel->tracking_number;
        });
    }
}
