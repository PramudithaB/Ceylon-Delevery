<?php

namespace App\Models;

use App\Enums\ParcelStatus;
use App\Enums\ScanType;
use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParcelScanEvent extends Model
{
    use AppendOnly;

    public $timestamps = false;

    protected $fillable = [
        'parcel_id', 'tracking_number', 'user_id', 'scan_type', 'previous_status',
        'new_status', 'warehouse_id', 'location', 'notes', 'scanned_at',
    ];

    protected function casts(): array
    {
        return [
            'scan_type' => ScanType::class,
            'previous_status' => ParcelStatus::class,
            'new_status' => ParcelStatus::class,
            'scanned_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ParcelScanEvent $event): void {
            $event->scanned_at ??= now();
        });
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }
}
