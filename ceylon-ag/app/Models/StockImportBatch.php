<?php

namespace App\Models;

use App\Enums\ImportBatchStatus;
use App\Enums\ImportSource;
use App\Enums\StockUnitStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockImportBatch extends Model
{
    /** Product rows (Bulk Upload, item API). */
    public const KIND_ITEMS = 'items';

    /** Customer orders (Bulk Order Entry, order API). One order = one item = one label. */
    public const KIND_ORDERS = 'orders';

    protected $fillable = [
        'batch_code', 'source', 'kind', 'status', 'original_filename', 'file_hash', 'stored_path',
        'idempotency_key', 'api_stock_sync_id', 'column_mapping', 'total_rows', 'valid_rows',
        'invalid_rows', 'excluded_rows', 'total_units', 'units_created',
        'processed_at', 'printed_at', 'printed_by', 'created_by', 'notes', 'error_message',
    ];

    protected function casts(): array
    {
        return [
            'source' => ImportSource::class,
            'status' => ImportBatchStatus::class,
            'column_mapping' => 'array',
            'processed_at' => 'datetime',
            'printed_at' => 'datetime',
        ];
    }

    public function isOrders(): bool
    {
        return $this->kind === self::KIND_ORDERS;
    }

    public function getRouteKeyName(): string
    {
        return 'batch_code';
    }

    public function rows(): HasMany
    {
        return $this->hasMany(StockImportRow::class)->orderBy('row_number');
    }

    public function units(): HasMany
    {
        return $this->hasMany(StockUnit::class);
    }

    public function printJobs(): HasMany
    {
        return $this->hasMany(StockPrintJob::class)->latest('opened_at');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function printer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'printed_by');
    }

    public function apiSync(): BelongsTo
    {
        return $this->belongsTo(ApiStockSync::class, 'api_stock_sync_id');
    }

    public function scopeNeedsPrinting(Builder $query): Builder
    {
        return $query->whereIn('status', [
            ImportBatchStatus::PendingPrint->value, ImportBatchStatus::Printing->value, ImportBatchStatus::PrintFailed->value,
        ]);
    }

    public function unprintedUnits(): HasMany
    {
        return $this->units()->whereIn('status', [
            StockUnitStatus::SavedPendingPrint->value, StockUnitStatus::Printing->value, StockUnitStatus::PrintFailed->value,
        ]);
    }
}
