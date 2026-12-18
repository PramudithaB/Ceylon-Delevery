<?php

namespace App\Models;

use App\Enums\CollectionMethod;
use App\Enums\CollectionStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money taken from the customer for one delivered parcel. Amounts are never edited: a mistake
 * is voided (or a payment rejected) and a new collection recorded, so the history stays.
 */
class CodCollection extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'payment_method' => CollectionMethod::class,
            'status' => CollectionStatus::class,
            'expected_amount' => 'decimal:2',
            'collected_amount' => 'decimal:2',
            'difference' => 'decimal:2',
            'collected_at' => 'datetime',
            'verified_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    /** Counted as collected: cash/other in the rider's hands, or a verified account payment. */
    public function scopeCounting(Builder $q): Builder
    {
        return $q->whereIn('status', CollectionStatus::countingValues());
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(StockUnit::class, 'stock_unit_id')->withTrashed();
    }

    public function rider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rider_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function hasDifference(): bool
    {
        return bccomp((string) $this->difference, '0', 2) !== 0;
    }
}
