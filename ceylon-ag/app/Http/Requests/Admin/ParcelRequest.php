<?php

namespace App\Http\Requests\Admin;

use App\Enums\PaymentMethod;
use App\Models\Parcel;
use App\Services\ParcelService;
use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ParcelRequest extends FormRequest
{
    public function authorize(): bool
    {
        $parcel = $this->route('parcel');

        return $parcel
            ? $this->user()->can('update', $parcel)
            : $this->user()->can('create', Parcel::class);
    }

    protected function prepareForValidation(): void
    {
        // Drop empty item rows the form leaves behind.
        if (! $this->has('items')) {
            return;
        }

        $items = collect($this->input('items', []))
            ->filter(fn ($row) => filled($row['product_id'] ?? null))
            ->values()
            ->all();

        $this->merge(['items' => $items]);
    }

    public function rules(): array
    {
        $phone = function (string $attribute, mixed $value, \Closure $fail): void {
            if (filled($value) && ! Phone::isValid($value)) {
                $fail('Enter a valid Sri Lankan phone number, e.g. 0771234567.');
            }
        };

        $money = ['nullable', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2'];

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:20', $phone],
            'alt_phone' => ['nullable', 'string', 'max:20', $phone, 'different:phone'],
            'address' => ['required', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:100'],
            'district' => ['nullable', 'string', Rule::in(config('courier.districts'))],
            'postal_code' => ['nullable', 'string', 'max:10'],

            'items' => ['required', 'array', 'min:1', 'max:'.config('courier.max_items_per_parcel')],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000'],

            'delivery_fee' => $money,
            'discount' => $money,
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'cod_amount' => $money,
            'special_instructions' => ['nullable', 'string', 'max:1000'],
        ];

        // Once the order is locked, its products and amounts are not sent or used.
        if ($this->orderLocked()) {
            foreach (['items', 'items.*.product_id', 'items.*.quantity', 'delivery_fee', 'discount', 'payment_method', 'cod_amount'] as $key) {
                $rules[$key] = ['exclude'];
            }
        }

        return $rules;
    }

    private function orderLocked(): bool
    {
        $parcel = $this->route('parcel');

        return $parcel instanceof Parcel && ! app(ParcelService::class)->orderIsEditable($parcel);
    }

    public function attributes(): array
    {
        return [
            'name' => 'customer name',
            'phone' => 'phone number',
            'alt_phone' => 'alternative phone',
            'items' => 'products',
            'items.*.product_id' => 'product',
            'items.*.quantity' => 'quantity',
            'cod_amount' => 'COD amount',
        ];
    }

    public function messages(): array
    {
        return ['items.required' => 'Add at least one product.'];
    }
}
