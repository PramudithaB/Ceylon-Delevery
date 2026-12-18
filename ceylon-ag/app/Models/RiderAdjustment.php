<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** An audited change to what a rider owes. Positive: owes more. Corrected only by a reversal row. */
class RiderAdjustment extends Model
{
    public const SHORTFALL = 'shortfall_charged';

    public const MANUAL = 'manual';

    public const REVERSAL = 'reversal';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function rider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rider_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(StockUnit::class, 'stock_unit_id')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_id');
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            self::SHORTFALL => 'Shortfall charged',
            self::REVERSAL => 'Reversal',
            default => 'Manual adjustment',
        };
    }
}
