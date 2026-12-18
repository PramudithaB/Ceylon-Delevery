<?php

namespace App\Support\Filters;

use App\Enums\ParcelStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Parcel;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * One place for the parcel list filters, so the screen and the export always match.
 */
class ParcelFilter
{
    public const KEYS = ['q', 'status', 'payment_status', 'payment_method', 'delivery_man', 'from', 'to'];

    public function __construct(private readonly array $filters) {}

    public static function fromRequest(Request $request): self
    {
        return new self(array_filter($request->only(self::KEYS), fn ($v) => $v !== null && $v !== ''));
    }

    public function all(): array
    {
        return $this->filters;
    }

    public function apply(Builder $query): Builder
    {
        $f = $this->filters;

        $query->search($f['q'] ?? null);

        if (($status = ParcelStatus::tryFrom($f['status'] ?? '')) !== null) {
            $query->where('status', $status->value);
        }

        if (($ps = PaymentStatus::tryFrom($f['payment_status'] ?? '')) !== null) {
            $query->where('payment_status', $ps->value);
        }

        if (($pm = PaymentMethod::tryFrom($f['payment_method'] ?? '')) !== null) {
            $query->where('payment_method', $pm->value);
        }

        if (isset($f['delivery_man'])) {
            $f['delivery_man'] === 'none'
                ? $query->whereNull('assigned_to')
                : $query->where('assigned_to', (int) $f['delivery_man']);
        }

        if ($from = $this->date($f['from'] ?? null)) {
            $query->where('created_at', '>=', LocalTime::startOfDay($from->toDateString()));
        }

        if ($to = $this->date($f['to'] ?? null)) {
            $query->where('created_at', '<', LocalTime::dayRange($to->toDateString())[1]);
        }

        return $query;
    }

    public function query(): Builder
    {
        return $this->apply(Parcel::query());
    }

    private function date(?string $value): ?Carbon
    {
        try {
            return $value ? Carbon::createFromFormat('Y-m-d', $value) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
