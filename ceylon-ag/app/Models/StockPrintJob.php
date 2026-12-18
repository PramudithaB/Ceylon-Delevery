<?php

namespace App\Models;

use App\Enums\PrintJobStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class StockPrintJob extends Model
{
    protected $fillable = [
        'job_code', 'stock_import_batch_id', 'type', 'scope', 'label_size', 'units_count', 'status',
        'opened_by', 'opened_at', 'confirmed_by', 'confirmed_at', 'labels_confirmed', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => PrintJobStatus::class,
            'opened_at' => 'datetime',
            'confirmed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'job_code';
    }

    public function isOpen(): bool
    {
        return $this->status === PrintJobStatus::Printing;
    }

    public function sizeLabel(): string
    {
        return config("stock.label_sizes.{$this->label_size}.0", $this->label_size);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(StockImportBatch::class, 'stock_import_batch_id');
    }

    public function units(): BelongsToMany
    {
        return $this->belongsToMany(StockUnit::class, 'stock_print_job_units');
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}
