<?php

namespace App\Services;

use App\Enums\ParcelStatus;
use App\Enums\PaymentMethod;
use App\Models\Customer;
use App\Models\Parcel;
use App\Models\Product;
use App\Models\User;
use App\Support\Money;
use App\Support\Phone;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creating, editing and cancelling parcels. Prices always come from the product
 * records and totals are worked out here, never taken from the browser.
 */
class ParcelService
{
    /** Order details (items and money) can change only before the parcel leaves the warehouse. */
    public const ORDER_EDITABLE = [ParcelStatus::Created, ParcelStatus::LabelPrinted, ParcelStatus::AtWarehouse];

    public function __construct(
        private readonly TrackingNumberGenerator $trackingNumbers,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{name:string, phone:string, alt_phone?:?string, address:string, city?:?string, district?:?string,
     *               postal_code?:?string, items:array<int, array{product_id:int, quantity:int}>, delivery_fee?:?string,
     *               discount?:?string, payment_method:string, cod_amount?:?string, special_instructions?:?string}  $data
     */
    public function create(array $data, User $by): Parcel
    {
        return DB::transaction(function () use ($data, $by): Parcel {
            $customer = $this->resolveCustomer($data);
            $lines = $this->buildLines($data['items']);
            $money = $this->totals($lines, $data);

            $parcel = new Parcel([
                ...$this->recipientFields($data),
                ...$money,
                'customer_id' => $customer->id,
                'payment_method' => $data['payment_method'],
                'special_instructions' => $data['special_instructions'] ?? null,
                'created_by' => $by->id,
            ]);
            $parcel->tracking_number = $this->trackingNumbers->generate();
            $parcel->barcode = $parcel->tracking_number;
            $parcel->save();

            $this->saveLines($parcel, $lines);

            $this->audit->log('parcel.created', $parcel, new: [
                'tracking_number' => $parcel->tracking_number,
                'customer_id' => $customer->id,
                'total_amount' => $parcel->total_amount,
                'cod_amount' => $parcel->cod_amount,
                'items' => $lines->map(fn ($l) => $l['product_name'].' × '.$l['quantity'])->implode(', '),
            ], user: $by);

            return $parcel->load('items');
        });
    }

    public function update(Parcel $parcel, array $data, User $by): Parcel
    {
        if ($parcel->status->isFinal()) {
            throw ValidationException::withMessages(['status' => 'A '.$parcel->status->label().' parcel cannot be edited.']);
        }

        return DB::transaction(function () use ($parcel, $data, $by): Parcel {
            $parcel = Parcel::whereKey($parcel->id)->lockForUpdate()->firstOrFail();
            $before = $parcel->only(['recipient_name', 'recipient_phone', 'delivery_address', 'total_amount', 'cod_amount', 'payment_method']);

            $parcel->fill([
                ...$this->recipientFields($data),
                'special_instructions' => $data['special_instructions'] ?? null,
            ]);

            if ($this->orderIsEditable($parcel)) {
                $parcel->items()->delete();

                $lines = $this->buildLines($data['items']);
                $parcel->fill([...$this->totals($lines, $data), 'payment_method' => $data['payment_method']]);
                $this->saveLines($parcel, $lines);
            }

            $parcel->save();
            $this->audit->log('parcel.updated', $parcel, $before,
                $parcel->only(array_keys($before)), $by);

            return $parcel->load('items');
        });
    }

    public function cancel(Parcel $parcel, string $reason, User $by): void
    {
        DB::transaction(function () use ($parcel, $reason, $by): void {
            $parcel = Parcel::whereKey($parcel->id)->lockForUpdate()->firstOrFail();

            if ($parcel->payments()->exists()) {
                throw ValidationException::withMessages(['reason' => 'This parcel has payments recorded and cannot be cancelled.']);
            }

            if (! $parcel->status->canTransitionTo(ParcelStatus::Cancelled)) {
                throw ValidationException::withMessages(['reason' => 'A parcel that is '.$parcel->status->label().' cannot be cancelled.']);
            }

            $parcel->transitionTo(ParcelStatus::Cancelled, $by, ['notes' => $reason]);
            $this->audit->log('parcel.cancelled', $parcel, new: ['reason' => $reason], user: $by);
        });
    }

    /** Opening the label for the first time moves a new parcel to "Label Printed". */
    public function markLabelPrinted(Parcel $parcel, User $by): void
    {
        if ($parcel->status === ParcelStatus::Created) {
            $parcel->transitionTo(ParcelStatus::LabelPrinted, $by, ['notes' => 'Label generated']);
        } elseif (! $parcel->label_printed_at) {
            $parcel->forceFill(['label_printed_at' => now()])->save();
        }
    }

    public function orderIsEditable(Parcel $parcel): bool
    {
        return in_array($parcel->status, self::ORDER_EDITABLE, true) && ! $parcel->payments()->exists();
    }

    // Internals

    private function resolveCustomer(array $data): Customer
    {
        $phone = Phone::normalize($data['phone']);
        $details = [
            'name' => $data['name'],
            'alt_phone' => Phone::normalize($data['alt_phone'] ?? null),
            'address' => $data['address'],
            'city' => $data['city'] ?? null,
            'district' => $data['district'] ?? null,
            'postal_code' => $data['postal_code'] ?? null,
        ];

        // A returning customer is matched by phone and their details are refreshed.
        $customer = Customer::where('phone', $phone)->lockForUpdate()->first();

        if ($customer) {
            $customer->update($details);

            return $customer;
        }

        return Customer::create([...$details, 'phone' => $phone]);
    }

    private function recipientFields(array $data): array
    {
        return [
            'recipient_name' => $data['name'],
            'recipient_phone' => Phone::normalize($data['phone']),
            'recipient_alt_phone' => Phone::normalize($data['alt_phone'] ?? null),
            'delivery_address' => $data['address'],
            'city' => $data['city'] ?? null,
            'district' => $data['district'] ?? null,
            'postal_code' => $data['postal_code'] ?? null,
        ];
    }

    /**
     * Merge repeated products, lock their rows and check they can be sold (active, priced).
     *
     * @return Collection<int, array{product:Product, product_name:string, sku:?string, quantity:int, unit_cents:int, line_cents:int}>
     */
    private function buildLines(array $items): Collection
    {
        $quantities = [];
        foreach ($items as $item) {
            $id = (int) $item['product_id'];
            $quantities[$id] = ($quantities[$id] ?? 0) + (int) $item['quantity'];
        }

        $products = Product::whereIn('id', array_keys($quantities))->lockForUpdate()->get()->keyBy('id');
        $errors = [];
        $lines = collect();

        foreach ($quantities as $id => $qty) {
            $product = $products->get($id);

            if (! $product || ! $product->isSellable()) {
                $errors['items'][] = ($product?->name ?? 'A product').' is not available: it is inactive or has no price set.';

                continue;
            }

            $unit = Money::toCents($product->price);
            $lines->push([
                'product' => $product,
                'product_name' => $product->name,
                'sku' => $product->sku,
                'quantity' => $qty,
                'unit_cents' => $unit,
                'line_cents' => $unit * $qty,
            ]);
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $lines;
    }

    private function totals(Collection $lines, array $data): array
    {
        $subtotal = $lines->sum('line_cents');
        $fee = Money::toCents($data['delivery_fee'] ?? 0);
        $discount = Money::toCents($data['discount'] ?? 0);

        if ($discount > $subtotal + $fee) {
            throw ValidationException::withMessages(['discount' => 'The discount cannot be more than the subtotal plus delivery fee.']);
        }

        $total = $subtotal + $fee - $discount;
        $codInput = Arr::get($data, 'cod_amount');
        $cod = ($codInput === null || $codInput === '')
            ? ($data['payment_method'] === PaymentMethod::Cod->value ? $total : 0)
            : Money::toCents($codInput);

        if ($cod > $total) {
            throw ValidationException::withMessages(['cod_amount' => 'The COD amount cannot be more than the total ('.Money::format(Money::fromCents($total)).').']);
        }

        return [
            'subtotal' => Money::fromCents($subtotal),
            'delivery_fee' => Money::fromCents($fee),
            'discount' => Money::fromCents($discount),
            'total_amount' => Money::fromCents($total),
            'cod_amount' => Money::fromCents($cod),
        ];
    }

    private function saveLines(Parcel $parcel, Collection $lines): void
    {
        foreach ($lines as $line) {
            $parcel->items()->create([
                'product_id' => $line['product']->id,
                'product_name' => $line['product_name'],
                'sku' => $line['sku'],
                'quantity' => $line['quantity'],
                'unit_price' => Money::fromCents($line['unit_cents']),
                'line_total' => Money::fromCents($line['line_cents']),
            ]);
        }
    }
}
