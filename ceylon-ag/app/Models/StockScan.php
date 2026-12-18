<?php

namespace App\Models;

use App\Enums\StockScanResult;
use App\Enums\StockScanType;
use App\Enums\StockUnitStatus;
use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockScan extends Model
{
    use AppendOnly;

    public $timestamps = false;

    protected $fillable = ['stock_unit_id', 'scanned_code', 'user_id', 'scan_type', 'result', 'status_at_scan', 'notes', 'scanned_at'];

    protected function casts(): array
    {
        return [
            'scan_type' => StockScanType::class,
            'result' => StockScanResult::class,
            'status_at_scan' => StockUnitStatus::class,
            'scanned_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (StockScan $scan) => $scan->scanned_at ??= now());
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(StockUnit::class, 'stock_unit_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
