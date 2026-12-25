<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_DELIVERY_MAN = 'delivery_man';

    /** Registered, but no Admin has chosen a role yet: no access to anything. */
    public const ROLE_PENDING = 'pending';

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    /** Account states shown to Admins, from status + is_active. */
    public const ACCOUNT_STATUSES = ['pending' => 'Pending approval', 'active' => 'Active', 'inactive' => 'Deactivated', 'rejected' => 'Rejected'];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'address',
        'password',
        'status',
        'is_active',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    public function scopeDeliveryMen(Builder $query): Builder
    {
        return $query->where('role', self::ROLE_DELIVERY_MAN);
    }

    /** Approved and active accounts: the only ones that may be given parcels. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_APPROVED)->where('is_active', true);
    }

    /** New registrations waiting for an Admin to choose Admin or Delivery Man. */
    public function scopeAwaitingRole(Builder $query): Builder
    {
        return $query->where('role', self::ROLE_PENDING)->where('status', self::STATUS_PENDING);
    }

    /** One of ACCOUNT_STATUSES. "Pending approval" is after a role was chosen (see awaitingRole). */
    public function scopeAccountStatus(Builder $query, string $key): Builder
    {
        return match ($key) {
            'pending' => $query->where('status', self::STATUS_PENDING)->where('role', '!=', self::ROLE_PENDING),
            'rejected' => $query->where('status', self::STATUS_REJECTED),
            'active' => $query->where('status', self::STATUS_APPROVED)->where('is_active', true),
            'inactive' => $query->where('status', self::STATUS_APPROVED)->where('is_active', false),
        };
    }

    /**
     * Accounts with parcels or money recorded as a rider, whatever their role is now. Reports use
     * it so the past deliveries of a rider who became Admin are not lost. Never for choosing a rider.
     */
    public function scopeWithRiderRecords(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->whereHas('riderParcels')->orWhereHas('codCollections')
            ->orWhereHas('riderSettlements')->orWhereHas('riderAdjustments'));
    }

    public function assignedParcels(): HasMany
    {
        return $this->hasMany(Parcel::class, 'assigned_to');
    }

    public function deliveryAssignments(): HasMany
    {
        return $this->hasMany(DeliveryAssignment::class, 'delivery_man_id');
    }

    public function deliveryAttempts(): HasMany
    {
        return $this->hasMany(DeliveryAttempt::class, 'delivery_man_id');
    }

    public function collectedPayments(): HasMany
    {
        return $this->hasMany(Payment::class, 'collected_by');
    }

    public function settlements(): HasMany
    {
        return $this->hasMany(DeliveryManSettlement::class, 'delivery_man_id');
    }

    /** Order parcels this rider is responsible for now (any status). */
    public function riderParcels(): HasMany
    {
        return $this->hasMany(StockUnit::class, 'rider_id');
    }

    public function riderAssignments(): HasMany
    {
        return $this->hasMany(RiderAssignment::class, 'rider_id');
    }

    public function codCollections(): HasMany
    {
        return $this->hasMany(CodCollection::class, 'rider_id');
    }

    public function riderSettlements(): HasMany
    {
        return $this->hasMany(RiderSettlement::class, 'rider_id');
    }

    public function riderAdjustments(): HasMany
    {
        return $this->hasMany(RiderAdjustment::class, 'rider_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(self::class, 'approved_by');
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function isDeliveryMan(): bool
    {
        return $this->role === self::ROLE_DELIVERY_MAN;
    }

    /** Has no role yet (a new or rejected registration). */
    public function needsRole(): bool
    {
        return $this->role === self::ROLE_PENDING;
    }

    /** A role that gives access: Admin or Delivery Man, never pending. */
    public function hasValidRole(): bool
    {
        return in_array($this->role, [self::ROLE_ADMIN, self::ROLE_DELIVERY_MAN], true);
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED && (bool) $this->is_active;
    }
}
