<?php

use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\V1\StockApiController;
use Illuminate\Support\Facades\Route;

/*
| Item API: bulk item registration. Authentication: `Authorization: Bearer <token>`
| (Admin → Item API). Docs: Admin → Item API → Docs, or docs/API.md.
*/

// Uptime monitoring: GET /api/health (no sign-in, no details beyond ok / unreachable).
Route::get('/health', HealthController::class)->middleware('throttle:60,1')->name('health');

Route::prefix('v1')->middleware('throttle:120,1')->group(function () {
    Route::middleware(['api.client:items:read', 'throttle:item-api'])->group(function () {
        Route::get('/products', [StockApiController::class, 'products']);
        Route::get('/items', [StockApiController::class, 'units']);
        Route::get('/items/{code}', [StockApiController::class, 'showUnit'])->where('code', '[A-Za-z0-9\-]{3,40}');
        Route::get('/batches/{batchCode}', [StockApiController::class, 'showBatch'])->where('batchCode', '[A-Za-z0-9\-]{5,40}');
    });

    Route::middleware(['api.client:items:write', 'throttle:item-api'])->group(function () {
        Route::post('/batches', [StockApiController::class, 'storeBatch']);
        Route::post('/orders', [StockApiController::class, 'storeOrders']);
    });
});
