<?php

namespace App\Models;

use App\Enums\AttemptOutcome;
use App\Enums\FailureReason;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DeliveryAttempt extends Model
{
    protected $fillable = [
        'parcel_id', 'delivery_assignment_id', 'delivery_man_id', 'attempt_number',
        'outcome', 'failure_reason', 'notes', 'attempted_at',
    ];

    protected function casts(): array
    {
        return [
            'outcome' => AttemptOutcome::class,
            'failure_reason' => FailureReason::class,
            'attempt_number' => 'integer',
            'attempted_at' => 'datetime',
        ];
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class)->withTrashed();
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(DeliveryAssignment::class, 'delivery_assignment_id');
    }

    public function deliveryMan(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivery_man_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
