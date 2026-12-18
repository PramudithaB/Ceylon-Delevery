<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A payment row is the only proof that money was received. COD is never counted
 * as collected until one of these exists.
 */
class Payment extends Model
{
    protected $fillable = [
        'parcel_id', 'amount', 'method', 'reference', 'idempotency_key',
        'delivery_attempt_id', 'collected_by', 'recorded_by', 'received_at', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'method' => PaymentMethod::class,
            'received_at' => 'datetime',
        ];
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class)->withTrashed();
    }

    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(DeliveryAttempt::class, 'delivery_attempt_id');
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(DeliveryManSettlement::class, 'settlement_id');
    }

    /** Cash a Delivery Man still holds: collected by them and not yet in a settlement. */
    public function scopeUnsettledCashFor(Builder $query, User|int $deliveryMan): Builder
    {
        return $query->where('collected_by', $deliveryMan instanceof User ? $deliveryMan->id : $deliveryMan)
            ->whereIn('method', [PaymentMethod::Cod->value, PaymentMethod::Cash->value])
            ->whereNull('settlement_id');
    }
}
