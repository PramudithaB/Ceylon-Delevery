<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApiStockSyncItem extends Model
{
    protected $fillable = [
        'api_stock_sync_id', 'api_client_id', 'external_reference', 'product_sku',
        'status', 'error', 'stock_import_row_id',
    ];

    public function sync(): BelongsTo
    {
        return $this->belongsTo(ApiStockSync::class, 'api_stock_sync_id');
    }
}
