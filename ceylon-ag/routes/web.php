<?php

use App\Http\Controllers\Admin\Api\ApiClientController;
use App\Http\Controllers\Admin\CustomerLookupController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\DeliveryManRegistrationController;
use App\Http\Controllers\Admin\Finance\AdjustmentController;
use App\Http\Controllers\Admin\Finance\CollectionController;
use App\Http\Controllers\Admin\Finance\FinanceController;
use App\Http\Controllers\Admin\Finance\FinanceReportController;
use App\Http\Controllers\Admin\Finance\SettlementController;
use App\Http\Controllers\Admin\Orders\OrderEntryController;
use App\Http\Controllers\Admin\ParcelController;
use App\Http\Controllers\Admin\ReconciliationController;
use App\Http\Controllers\Admin\RiderController;
use App\Http\Controllers\Admin\Stock\AssignmentController;
use App\Http\Controllers\Admin\Stock\BulkOrderHistoryController;
use App\Http\Controllers\Admin\Stock\DeliveryOutcomeController;
use App\Http\Controllers\Admin\Stock\ShippingController;
use App\Http\Controllers\Admin\Stock\StockImportController;
use App\Http\Controllers\Admin\Stock\StockPrintController;
use App\Http\Controllers\Admin\Stock\StockUnitController;
use App\Http\Controllers\Admin\Stock\WarehouseController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Delivery\DashboardController as DeliveryDashboardController;
use App\Http\Controllers\Delivery\RiderMoneyController;
use App\Http\Controllers\Delivery\RiderParcelController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Public\TrackingController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'public-home')->name('home');
Route::get('/track', [TrackingController::class, 'show'])->name('tracking.show')->middleware('throttle:tracking');

Route::get('/dashboard', function () {
    $user = request()->user();

    abort_unless($user?->hasValidRole(), 403, 'Your account has no valid role.');

    return $user->isAdmin()
        ? redirect()->route('admin.dashboard')
        : redirect()->route('delivery.dashboard');
})->middleware('auth')->name('dashboard');

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
    Route::post('/delivery-men/{user}/approve', [DeliveryManRegistrationController::class, 'approve'])->name('delivery-men.approve');
    Route::post('/delivery-men/{user}/reject', [DeliveryManRegistrationController::class, 'reject'])->name('delivery-men.reject');

    // User Management: every account, whatever its role; roles are Admin or Delivery Man
    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
    Route::post('/users', [UserController::class, 'store'])->name('users.store')->middleware('throttle:30,1');
    Route::get('/users/{user}', [UserController::class, 'show'])->name('users.show');
    Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
    Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::post('/users/{user}/activate', [UserController::class, 'activate'])->name('users.activate');
    Route::post('/users/{user}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');
    Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
    Route::post('/users/{user}/assign-role', [UserController::class, 'assignRole'])->name('users.assign-role')->middleware('throttle:30,1');
    Route::patch('/users/{user}/role', [UserController::class, 'updateRole'])->name('users.role')->middleware('throttle:30,1');

    // Riders (Delivery Man accounts)
    Route::get('/riders', [RiderController::class, 'index'])->name('riders.index');
    Route::get('/riders/{rider}', [RiderController::class, 'show'])->name('riders.show');
    Route::put('/riders/{rider}', [RiderController::class, 'update'])->name('riders.update');
    Route::post('/riders/{rider}/deactivate', [RiderController::class, 'deactivate'])->name('riders.deactivate');
    Route::post('/riders/{rider}/activate', [RiderController::class, 'activate'])->name('riders.activate');
    Route::post('/riders/bulk-delete', [RiderController::class, 'bulkDestroy'])->name('riders.bulk-destroy');
    Route::delete('/riders/{rider}', [RiderController::class, 'destroy'])->name('riders.destroy');

    // Rider Reconciliation: one rider's day, scan back Returned / Rescheduled, confirm Delivered
    Route::get('/reconciliation', [ReconciliationController::class, 'index'])->name('reconciliation.index');
    Route::post('/reconciliation/scan', [ReconciliationController::class, 'scan'])->name('reconciliation.scan')->middleware('throttle:240,1');
    Route::post('/reconciliation/confirm-delivered', [ReconciliationController::class, 'confirmDelivered'])->name('reconciliation.confirm');

    // Assign Parcels: who has which parcel, and the history of each assignment
    Route::get('/assign-parcels', [AssignmentController::class, 'index'])->name('assignments.index');
    Route::get('/assign-parcels/{unit}/history', [AssignmentController::class, 'history'])->name('assignments.history');
    Route::post('/assign-parcels/reassign', [AssignmentController::class, 'reassign'])->name('assignments.reassign')->middleware('throttle:60,1');

    // Finance: customer COD collections, rider settlements, adjustments and reports
    Route::prefix('finance')->name('finance.')->group(function () {
        Route::get('/', [FinanceController::class, 'index'])->name('index');
        Route::get('/riders/{rider}', [FinanceController::class, 'rider'])->name('riders.show');
        Route::get('/collections', [CollectionController::class, 'index'])->name('collections.index');
        Route::post('/collections', [CollectionController::class, 'store'])->name('collections.store');
        Route::post('/collections/{collection}/verify', [CollectionController::class, 'verify'])->name('collections.verify');
        Route::post('/collections/{collection}/reject', [CollectionController::class, 'reject'])->name('collections.reject');
        Route::post('/collections/{collection}/review', [CollectionController::class, 'review'])->name('collections.review');
        Route::post('/collections/bulk-void', [CollectionController::class, 'bulkVoid'])->name('collections.bulk-void');
        Route::post('/collections/{collection}/void', [CollectionController::class, 'void'])->name('collections.void');
        Route::get('/settlements', [SettlementController::class, 'index'])->name('settlements.index');
        Route::post('/settlements', [SettlementController::class, 'store'])->name('settlements.store')->middleware('throttle:60,1');
        Route::get('/settlements/{settlement}', [SettlementController::class, 'show'])->name('settlements.show');
        Route::get('/settlements/{settlement}/receipt.pdf', [SettlementController::class, 'pdf'])->name('settlements.pdf');
        Route::post('/settlements/bulk-cancel', [SettlementController::class, 'bulkVoid'])->name('settlements.bulk-void');
        Route::post('/settlements/{settlement}/void', [SettlementController::class, 'void'])->name('settlements.void');
        Route::post('/adjustments', [AdjustmentController::class, 'store'])->name('adjustments.store');
        Route::post('/adjustments/{adjustment}/reverse', [AdjustmentController::class, 'reverse'])->name('adjustments.reverse');
        Route::get('/reports', [FinanceReportController::class, 'index'])->name('reports');
        Route::get('/reports/export', [FinanceReportController::class, 'export'])->name('reports.export')->middleware('throttle:30,1');
    });

    // Parcels
    Route::get('/parcels/export', [ParcelController::class, 'export'])->name('parcels.export');
    Route::get('/parcels/labels', [ParcelController::class, 'labels'])->name('parcels.labels');
    Route::get('/parcels/{parcel}/label', [ParcelController::class, 'label'])->name('parcels.label');
    Route::post('/parcels/{parcel}/cancel', [ParcelController::class, 'cancel'])->name('parcels.cancel');
    Route::resource('parcels', ParcelController::class)->except('destroy');
    Route::get('/customers/lookup', CustomerLookupController::class)->name('customers.lookup');

    // Item API: clients (tokens), submission history, docs
    Route::controller(ApiClientController::class)->group(function () {
        Route::get('/api-clients', 'index')->name('api-clients.index');
        Route::post('/api-clients', 'store')->name('api-clients.store');
        Route::post('/api-clients/{client}/rotate', 'rotate')->name('api-clients.rotate');
        Route::post('/api-clients/{client}/toggle', 'toggle')->name('api-clients.toggle');
        Route::get('/api-syncs', 'syncs')->name('api-syncs.index');
        Route::get('/api-syncs/{sync}', 'sync')->name('api-syncs.show');
        Route::get('/api-docs', 'docs')->name('api-docs');
    });

    // In Warehouse: items whose label printing was confirmed, nothing else
    Route::get('/warehouse', [WarehouseController::class, 'index'])->name('warehouse.index');
    Route::post('/warehouse/ship', [WarehouseController::class, 'ship'])->name('warehouse.ship')->middleware('throttle:600,1');
    Route::get('/shipping', [ShippingController::class, 'index'])->name('shipping.index');
    Route::post('/shipping/scan', [ShippingController::class, 'scan'])->name('shipping.scan')->middleware('throttle:600,1');
    Route::post('/shipping/deliver', [ShippingController::class, 'deliver'])->name('shipping.deliver')->middleware('throttle:30,1');
    Route::get('/returned', [DeliveryOutcomeController::class, 'returned'])->name('returned.index');
    Route::get('/rescheduled', [DeliveryOutcomeController::class, 'rescheduled'])->name('rescheduled.index');
    Route::post('/rescheduled/scan', [DeliveryOutcomeController::class, 'rescheduledScan'])->name('rescheduled.scan')->middleware('throttle:600,1');
    Route::get('/delivered', [DeliveryOutcomeController::class, 'delivered'])->name('delivered.index');
    Route::get('/warehouse/scan', [WarehouseController::class, 'scan'])->name('warehouse.scan');
    Route::post('/warehouse/scan', [WarehouseController::class, 'scanStore'])->name('warehouse.scan.store')->middleware('throttle:240,1');

    // Label printing (mandatory before items reach the warehouse)
    Route::post('/bulk-uploads/{batch}/print', [StockPrintController::class, 'open'])->name('stock-imports.print');
    Route::post('/bulk-uploads/{batch}/reprint', [StockPrintController::class, 'reprint'])->name('stock-imports.reprint');
    Route::get('/bulk-uploads/{batch}/labels', [StockPrintController::class, 'batchLabels'])->name('stock-imports.labels');
    Route::get('/bulk-uploads/{batch}/labels.pdf', [StockPrintController::class, 'batchPdf'])->name('stock-imports.labels-pdf')->middleware('throttle:20,1');
    Route::prefix('label-prints/{job}')->name('stock-print-jobs.')->controller(StockPrintController::class)->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('/labels', 'labels')->name('labels');
        Route::get('/labels.pdf', 'pdf')->name('pdf')->middleware('throttle:20,1');
        Route::post('/confirm', 'confirm')->name('confirm');
        Route::post('/fail', 'fail')->name('fail');
        Route::post('/cancel', 'cancel')->name('cancel');
    });

    // Items: find by scan, item detail
    Route::get('/items/lookup', [StockUnitController::class, 'lookup'])->name('stock-units.lookup');
    Route::get('/items/{unit}', [StockUnitController::class, 'show'])->name('stock-units.show');
    Route::post('/items/bulk-delete', [StockUnitController::class, 'bulkDestroy'])->name('stock-units.bulk-destroy');
    Route::delete('/items/{unit}', [StockUnitController::class, 'destroy'])->name('stock-units.destroy');

    // Bulk Order Entry: paste orders from Excel, check, save all, then print labels
    Route::prefix('order-entry')->name('order-entry.')->controller(OrderEntryController::class)->group(function () {
        Route::get('/', 'create')->name('create');
        Route::post('/', 'store')->name('store')->middleware('throttle:10,1');
        Route::post('/parts', 'part')->name('part')->middleware('throttle:120,1');
        Route::post('/check', 'check')->name('check')->middleware('throttle:120,1');
        Route::post('/cities', 'cities')->name('cities')->middleware('throttle:240,1');
    });

    // Bulk Order History: every saved Bulk Order Entry batch, its parcels and print records (read only)
    Route::get('/bulk-order-history', [BulkOrderHistoryController::class, 'index'])->name('bulk-history.index');
    Route::get('/bulk-order-history/{batch}', [BulkOrderHistoryController::class, 'show'])->name('bulk-history.show');

    // Saved batches (from Bulk Order Entry and the API): details, older drafts, save
    Route::prefix('bulk-uploads')->name('stock-imports.')->controller(StockImportController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/bulk-delete', 'bulkDestroy')->name('bulk-destroy');
        Route::get('/{batch}', 'show')->name('show');
        Route::post('/{batch}/exclude-invalid', 'excludeInvalid')->name('exclude-invalid');
        Route::post('/{batch}/cancel', 'cancel')->name('cancel');
        Route::post('/{batch}/save', 'save')->name('save')->middleware('throttle:10,1');
        Route::get('/{batch}/progress', 'progress')->name('progress');
        Route::scopeBindings()->group(function () {
            Route::patch('/{batch}/rows/{row}', 'updateRow')->name('rows.update');
            Route::post('/{batch}/rows/{row}/toggle', 'toggleRow')->name('rows.toggle');
        });
    });
});

// Rider (Delivery Man) pages: every query is limited to the logged-in rider's own parcels and money.
Route::middleware(['auth', 'delivery_man'])->prefix('delivery')->name('delivery.')->group(function () {
    Route::get('/dashboard', [DeliveryDashboardController::class, 'index'])->name('dashboard');
    Route::get('/parcels', [RiderParcelController::class, 'index'])->name('parcels.index');
    Route::get('/parcels/{unit}', [RiderParcelController::class, 'show'])->name('parcels.show');
    Route::post('/parcels/{unit}/deliver', [RiderParcelController::class, 'deliver'])->name('parcels.deliver')->middleware('throttle:60,1');
    Route::post('/parcels/{unit}/return', [RiderParcelController::class, 'markReturned'])->name('parcels.return')->middleware('throttle:60,1');
    Route::post('/parcels/{unit}/reschedule', [RiderParcelController::class, 'reschedule'])->name('parcels.reschedule')->middleware('throttle:60,1');
    Route::get('/money', [RiderMoneyController::class, 'index'])->name('money');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
});

require __DIR__.'/auth.php';
