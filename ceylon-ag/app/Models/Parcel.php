<?php

namespace App\Models;

use App\Enums\ParcelStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\InvalidParcelTransition;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Parcel extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * Status, assignment and payment totals are deliberately not fillable:
     * they only change through transitionTo() and syncPaymentTotals().
     */
    protected $fillable = [
        'tracking_number', 'barcode', 'customer_id',
        'recipient_name', 'recipient_phone', 'recipient_alt_phone',
        'delivery_address', 'city', 'district', 'postal_code',
        'subtotal', 'delivery_fee', 'discount', 'total_amount',
        'payment_method', 'cod_amount', 'special_instructions',
        'warehouse_id', 'created_by',
    ];

    protected $attributes = [
        'status' => 'created',
        'payment_status' => 'unpaid',
    ];

    protected function casts(): array
    {
        return [
            'status' => ParcelStatus::class,
            'payment_method' => PaymentMethod::class,
            'payment_status' => PaymentStatus::class,
            'subtotal' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'discount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'cod_amount' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'attempts_count' => 'integer',
            'label_printed_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Every parcel's history starts with a "created" entry.
        static::created(function (Parcel $parcel): void {
            $parcel->statusHistory()->create([
                'from_status' => null,
                'to_status' => ParcelStatus::Created->value,
                'user_id' => $parcel->created_by,
                'warehouse_id' => $parcel->warehouse_id,
                'notes' => 'Parcel created',
            ]);
        });
    }

    // Relationships

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(ParcelItem::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function deliveryMan(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(DeliveryAssignment::class)->latest('assigned_at');
    }

    public function activeAssignment(): HasOne
    {
        return $this->hasOne(DeliveryAssignment::class)->where('status', 'active')->latestOfMany('assigned_at');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(DeliveryAttempt::class)->orderBy('attempt_number');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** The physical bottles scanned into this parcel. */
    public function stockUnits(): HasMany
    {
        return $this->hasMany(StockUnit::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(ParcelStatusHistory::class)->orderBy('created_at')->orderBy('id');
    }

    public function scanEvents(): HasMany
    {
        return $this->hasMany(ParcelScanEvent::class)->orderBy('scanned_at')->orderBy('id');
    }

    // Scopes

    public function scopeStatus(Builder $query, ParcelStatus|string|null $status): Builder
    {
        return $status ? $query->where('status', $status instanceof ParcelStatus ? $status->value : $status) : $query;
    }

    /** Parcels a given Delivery Man may see. Every delivery-side query must go through this. */
    public function scopeAssignedTo(Builder $query, User|int $user): Builder
    {
        return $query->where('assigned_to', $user instanceof User ? $user->id : $user);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        return $term === '' ? $query : $query->where(function (Builder $q) use ($term) {
            $q->where('tracking_number', 'like', "%{$term}%")
                ->orWhere('barcode', $term)
                ->orWhere('recipient_name', 'like', "%{$term}%")
                ->orWhere('recipient_phone', 'like', "%{$term}%");
        });
    }

    public static function findByCode(string $code): ?self
    {
        $code = strtoupper(trim($code));

        return static::query()->where('barcode', $code)->orWhere('tracking_number', $code)->first();
    }

    // Behaviour

    /**
     * Move the parcel to a new status and write the history row in the same transaction.
     *
     * @param  array{warehouse_id?: int|null, location?: string|null, notes?: string|null}  $context
     *
     * @throws InvalidParcelTransition
     */
    public function transitionTo(ParcelStatus $to, ?User $by, array $context = []): void
    {
        $from = $this->status;

        if (! $from->canTransitionTo($to)) {
            throw InvalidParcelTransition::between($from, $to);
        }

        DB::transaction(function () use ($from, $to, $by, $context): void {
            $this->status = $to;

            if (array_key_exists('warehouse_id', $context)) {
                $this->warehouse_id = $context['warehouse_id'];
            }

            if ($to === ParcelStatus::Delivered) {
                $this->delivered_at = now();
            }

            if ($to === ParcelStatus::LabelPrinted && ! $this->label_printed_at) {
                $this->label_printed_at = now();
            }

            $this->save();

            $this->statusHistory()->create([
                'from_status' => $from->value,
                'to_status' => $to->value,
                'user_id' => $by?->id,
                'warehouse_id' => $context['warehouse_id'] ?? $this->warehouse_id,
                'location' => $context['location'] ?? null,
                'notes' => $context['notes'] ?? null,
            ]);
        });
    }

    /** Recompute amount_paid and payment_status from the saved payment records. */
    public function syncPaymentTotals(): void
    {
        $paidCents = $this->payments()->get(['amount'])->sum(fn (Payment $p) => Money::toCents($p->amount));
        $totalCents = Money::toCents($this->total_amount);

        $this->amount_paid = Money::fromCents($paidCents);
        $this->payment_status = match (true) {
            $paidCents <= 0 => PaymentStatus::Unpaid,
            $paidCents >= $totalCents => PaymentStatus::Paid,
            default => PaymentStatus::PartiallyPaid,
        };
        $this->save();
    }

    public function balanceDue(): string
    {
        return Money::fromCents(max(0, Money::toCents($this->total_amount) - Money::toCents($this->amount_paid)));
    }
}
