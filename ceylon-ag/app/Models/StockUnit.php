<?php

namespace App\Models;

use App\Enums\StockUnitStatus;
use App\Services\Stock\StockCodeGenerator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One physical item. Status changes only through StockLedger, which also writes
 * the movement history, so "status" is deliberately not fillable.
 */
class StockUnit extends Model
{
    use SoftDeletes; // Admin delete: the item leaves every list, its history stays

    protected $fillable = [
        'unit_code', 'waybill_code', 'barcode', 'product_id', 'variant', 'stock_import_batch_id',
        'stock_import_row_id', 'batch_number', 'reference_number', 'external_reference', 'received_date',
        'order_number', 'customer_name', 'customer_address', 'city', 'customer_phone', 'customer_phone_2', 'cod_amount',
        'order_description', 'remarks',
    ];

    protected function casts(): array
    {
        return [
            'status' => StockUnitStatus::class,
            'received_date' => 'date',
            'printed_at' => 'datetime',
            'allocated_at' => 'datetime',
            'dispatched_at' => 'datetime',
            'shipped_at' => 'datetime',
            'returned_at' => 'datetime',
            'rescheduled_at' => 'datetime',
            'delivered_at' => 'datetime',
            'assigned_at' => 'datetime',
            'print_count' => 'integer',
            'cod_amount' => 'decimal:2',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'unit_code';
    }

    /** Registered from an order (Bulk Order Entry or the order API) rather than a product row. */
    public function isOrder(): bool
    {
        return $this->order_number !== null;
    }

    /** What the item is, in one line: the product, or the order and its customer. */
    public function title(): string
    {
        return $this->isOrder()
            ? "Order {$this->order_number} · {$this->customer_name}"
            : (string) $this->product?->name;
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(StockImportBatch::class, 'stock_import_batch_id');
    }

    public function importRow(): BelongsTo
    {
        return $this->belongsTo(StockImportRow::class, 'stock_import_row_id');
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class)->withTrashed();
    }

    public function printConfirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'print_confirmed_by');
    }

    public function shipper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shipped_by');
    }

    public function returner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'returned_by');
    }

    public function rescheduler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rescheduled_by');
    }

    public function deliverer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivered_by');
    }

    /** The rider responsible for this parcel now. */
    public function rider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rider_id');
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    /** Every assignment, newest first. */
    public function riderAssignments(): HasMany
    {
        return $this->hasMany(RiderAssignment::class)->latest('assigned_at')->latest('id');
    }

    public function codCollections(): HasMany
    {
        return $this->hasMany(CodCollection::class)->latest('id');
    }

    /** The active collection (at most one: enforced by cod_collections.active_key). */
    public function codCollection(): HasOne
    {
        return $this->hasOne(CodCollection::class)->whereNotNull('active_key');
    }

    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class)->orderBy('created_at')->orderBy('id');
    }

    public function scans(): HasMany
    {
        return $this->hasMany(StockScan::class)->orderBy('scanned_at');
    }

    public function printJobs(): BelongsToMany
    {
        return $this->belongsToMany(StockPrintJob::class, 'stock_print_job_units');
    }

    /** The In Warehouse page and the API both start from this scope. */
    public function scopeWarehouseVisible(Builder $query): Builder
    {
        return $query->whereIn('status', array_map(fn ($s) => $s->value, StockUnitStatus::warehouseVisible()));
    }

    /** Labels printed and confirmed (In Warehouse, Shipping, …): what the API may show. */
    public function scopeLabelConfirmed(Builder $query): Builder
    {
        return $query->whereIn('status', array_map(fn ($s) => $s->value, StockUnitStatus::labelConfirmed()));
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->whereIn('status', array_map(fn ($s) => $s->value, StockUnitStatus::available()));
    }

    public static function findByCode(string $code, bool $withDeleted = false): ?self
    {
        $code = strtoupper(trim($code));

        // A misread barcode fails its check digit: don't guess, ask for a rescan.
        if (StockCodeGenerator::looksLikeBarcode($code) && ! StockCodeGenerator::isValidBarcode($code)) {
            return null;
        }

        return static::query()
            ->when($withDeleted, fn ($q) => $q->withTrashed())
            ->where(fn ($q) => $q->where('barcode', $code)
                ->orWhere('unit_code', $code)
                ->orWhere('waybill_code', $code)
                ->orWhere('order_number', trim($code)))
            ->first();
    }
}
