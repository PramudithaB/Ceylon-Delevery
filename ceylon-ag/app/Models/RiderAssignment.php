<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One assignment of a parcel to a rider. Never edited after it ends; a reassignment adds a new row. */
class RiderAssignment extends Model
{
    /**
     * Last line of defence: an assignment row can only name a Delivery Man account.
     * (Who may be assigned is checked fully, active and approved too, in RiderAssignmentService.)
     */
    protected static function booted(): void
    {
        static::creating(function (self $assignment) {
            if (User::whereKey($assignment->rider_id)->value('role') !== User::ROLE_DELIVERY_MAN) {
                throw new \DomainException('Parcels can only be assigned to Delivery Man accounts.');
            }
        });
    }

    protected $fillable = ['stock_unit_id', 'rider_id', 'assigned_by', 'assigned_at', 'status_at_assignment', 'source', 'notes'];

    protected function casts(): array
    {
        return ['assigned_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(StockUnit::class, 'stock_unit_id')->withTrashed();
    }

    public function rider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rider_id');
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function ender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by');
    }
}
