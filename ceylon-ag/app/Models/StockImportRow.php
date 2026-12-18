<?php

namespace App\Models;

use App\Enums\ImportRowStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockImportRow extends Model
{
    protected $fillable = [
        'stock_import_batch_id', 'row_number', 'raw', 'input', 'edited', 'product_id', 'product_name', 'sku', 'variant',
        'batch_number', 'reference_number',
        'received_date', 'notes', 'details', 'external_reference', 'status', 'errors', 'warnings', 'duplicate_of_row',
    ];

    protected function casts(): array
    {
        return [
            'raw' => 'array',
            'input' => 'array',
            'edited' => 'boolean',
            'errors' => 'array',
            'warnings' => 'array',
            'status' => ImportRowStatus::class,
            'received_date' => 'date',
            'details' => 'array',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(StockImportBatch::class, 'stock_import_batch_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function units(): HasMany
    {
        return $this->hasMany(StockUnit::class);
    }
}
