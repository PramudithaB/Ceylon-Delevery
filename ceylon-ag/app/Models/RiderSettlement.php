<?php

namespace App\Models;

use App\Enums\CollectionMethod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money a rider handed over to the company, received by an Admin. Voided, never edited or deleted. */
class RiderSettlement extends Model
{
    public const RECEIVED = 'received';

    public const VOIDED = 'voided';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'payment_method' => CollectionMethod::class,
            'amount' => 'decimal:2',
            'balance_before' => 'decimal:2',
            'balance_after' => 'decimal:2',
            'received_at' => 'datetime',
            'for_date' => 'date',
            'voided_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    public function scopeReceived(Builder $q): Builder
    {
        return $q->where('status', self::RECEIVED);
    }

    /** Shown as "Received" or "Cancelled" (stored as voided). */
    public function statusLabel(): string
    {
        return $this->isVoided() ? 'Cancelled' : 'Received';
    }

    /** Status of this payment: Cancelled, or whether it left the rider owing anything. */
    public function paymentStatus(): array
    {
        return match (true) {
            $this->isVoided() => ['label' => 'Cancelled', 'color' => 'secondary'],
            (float) $this->balance_after > 0 => ['label' => 'Partially Paid', 'color' => 'warning'],
            default => ['label' => 'Fully Paid', 'color' => 'success'],
        };
    }

    public function isVoided(): bool
    {
        return $this->status === self::VOIDED;
    }

    public function rider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rider_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }
}
