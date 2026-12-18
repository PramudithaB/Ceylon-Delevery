<?php

namespace App\Models;

use App\Enums\StockUnitStatus;
use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class StockMovement extends Model
{
    use AppendOnly;

    public const UPDATED_AT = null;

    protected $fillable = ['stock_unit_id', 'from_status', 'to_status', 'user_id', 'source', 'reference_type', 'reference_id', 'notes'];

    protected function casts(): array
    {
        return [
            'from_status' => StockUnitStatus::class,
            'to_status' => StockUnitStatus::class,
            'created_at' => 'datetime',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(StockUnit::class, 'stock_unit_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}
