<?php

namespace App\Models;

use App\Enums\ApiSyncStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ApiStockSync extends Model
{
    protected $fillable = [
        'api_client_id', 'idempotency_key', 'request_hash', 'external_batch_reference', 'status',
        'http_status', 'request_payload', 'response_payload', 'error_message', 'items_count',
        'units_created', 'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'status' => ApiSyncStatus::class,
            'request_payload' => 'array',
            'response_payload' => 'array',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(ApiClient::class, 'api_client_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ApiStockSyncItem::class);
    }

    public function batch(): HasOne
    {
        return $this->hasOne(StockImportBatch::class);
    }
}
