<?php

namespace App\Models;

use App\Enums\SettlementStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DeliveryManSettlement extends Model
{
    protected $fillable = [
        'reference', 'delivery_man_id', 'expected_amount', 'declared_amount', 'received_amount',
        'status', 'submitted_at', 'verified_by', 'verified_at', 'settled_at', 'notes', 'admin_notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => SettlementStatus::class,
            'expected_amount' => 'decimal:2',
            'declared_amount' => 'decimal:2',
            'received_amount' => 'decimal:2',
            'submitted_at' => 'datetime',
            'verified_at' => 'datetime',
            'settled_at' => 'datetime',
        ];
    }

    public function deliveryMan(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivery_man_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'settlement_id');
    }
}
