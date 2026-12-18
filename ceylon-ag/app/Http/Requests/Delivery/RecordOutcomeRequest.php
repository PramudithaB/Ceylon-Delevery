<?php

namespace App\Http\Requests\Delivery;

use App\Enums\CollectionMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Delivered (with the COD collected), Returned or Rescheduled, recorded by the rider. */
class RecordOutcomeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('handleAsRider', $this->route('unit')) ?? false;
    }

    public function rules(): array
    {
        $delivering = $this->routeIs('delivery.parcels.deliver');
        $cod = (float) ($this->route('unit')?->cod_amount ?? 0);
        $method = CollectionMethod::tryFrom((string) $this->input('payment_method'));

        return [
            'amount' => [Rule::requiredIf($delivering && $cod > 0), 'nullable', 'decimal:0,2', 'min:0', 'max:9999999.99'],
            'payment_method' => [Rule::requiredIf($delivering && ($cod > 0 || (float) $this->input('amount') > 0)), 'nullable', Rule::enum(CollectionMethod::class)],
            'payment_reference' => [Rule::requiredIf($delivering && $method?->needsVerification() && (float) $this->input('amount') > 0), 'nullable', 'string', 'max:100'],
            'remark' => ['nullable', 'string', 'max:500'],
            'key' => ['nullable', 'uuid'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.required' => 'Enter the amount you collected from the customer.',
            'payment_method.required' => 'Choose how the customer paid.',
            'payment_reference.required' => 'Enter the payment reference (transaction or slip number) so the office can verify it.',
        ];
    }

    /** @return array{amount: ?string, method: ?CollectionMethod, reference: ?string, remark: ?string, key: ?string} */
    public function outcomeData(): array
    {
        return [
            'amount' => $this->filled('amount') ? number_format((float) $this->input('amount'), 2, '.', '') : '0.00',
            'method' => CollectionMethod::tryFrom((string) $this->input('payment_method')),
            'reference' => $this->input('payment_reference'),
            'remark' => $this->input('remark'),
            'key' => $this->input('key'),
        ];
    }
}
