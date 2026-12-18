<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\StoreController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Catalog\BrandController;
use App\Http\Controllers\Catalog\CategoryController;
use App\Http\Controllers\Catalog\LabelController;
use App\Http\Controllers\Catalog\ProductController;
use App\Http\Controllers\Catalog\TaxRuleController;
use App\Http\Controllers\Catalog\UnitController;
use App\Http\Controllers\Admin\CurrencyController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\Procurement\PurchaseController;
use App\Http\Controllers\Procurement\PurchaseReturnController;
use App\Http\Controllers\Procurement\SupplierController;
use App\Http\Controllers\Procurement\SupplierPaymentController;
use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\Sales\RefundController;
use App\Http\Controllers\Sales\ReturnReasonController;
use App\Http\Controllers\Sales\SaleController;
use App\Http\Controllers\Stock\AdjustmentController;
use App\Http\Controllers\Stock\AdjustmentReasonController;
use App\Http\Controllers\Stock\AlertController;
use App\Http\Controllers\Stock\AvailableStockController;
use App\Http\Controllers\Stock\BatchController;
use App\Http\Controllers\Stock\StockActivityController;
use App\Http\Controllers\Stock\StockTakeController;
use App\Http\Controllers\Stock\TransferController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| CoreStock24 web routes
|--------------------------------------------------------------------------
| Every route below the auth group is permission-checked with the "can:" middleware
| using the keys listed in App\Support\Permissions.
*/

Route::get('/login', [LoginController::class, 'show'])->name('login')->middleware('guest');
Route::post('/login', [LoginController::class, 'login'])->middleware('guest');
Route::post('/logout', [LoginController::class, 'logout'])->name('logout')->middleware('auth');
Route::post('/locale-guest/{locale}', [LocaleController::class, 'switchLocale'])->name('switch-locale.guest')->middleware('guest');

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/counts', [DashboardController::class, 'counts'])->name('dashboard.counts');
    Route::post('/switch-store/{store}', [LoginController::class, 'switchStore'])->name('switch-store');
    Route::post('/locale/{locale}', [LocaleController::class, 'switchLocale'])->name('switch-locale');
    Route::post('/currency/{code}', [LocaleController::class, 'switchCurrency'])->name('switch-currency');

    // Administration -> Currencies & exchange rates
    Route::middleware('can:settings.manage')->group(function () {
        Route::resource('currencies', CurrencyController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::post('currencies/{currency}/base', [CurrencyController::class, 'setBase'])->name('currencies.base');
    });
    Route::get('/search', [DashboardController::class, 'search'])->name('search');
    Route::get('/lookup/products', [ProductController::class, 'lookup'])->name('lookup.products');

    // ---- Catalog (M2, M3, M4) -------------------------------------------------------
    Route::middleware('can:products.view')->group(function () {
        Route::get('products/export', [ProductController::class, 'export'])->name('products.export')->middleware('can:products.export');
        Route::get('products/import', [ProductController::class, 'importForm'])->name('products.import')->middleware('can:products.import');
        Route::post('products/import', [ProductController::class, 'import'])->middleware('can:products.import');
        Route::post('products/bulk', [ProductController::class, 'bulk'])->name('products.bulk')->middleware('can:products.update');
        Route::resource('products', ProductController::class)
            ->middlewareFor(['create', 'store'], 'can:products.create')
            ->middlewareFor(['edit', 'update'], 'can:products.update')
            ->middlewareFor('destroy', 'can:products.delete');
        Route::post('products/{product}/locations', [ProductController::class, 'saveLocations'])->name('products.locations')->middleware('can:products.update');
        Route::post('products/{product}/store-prices', [ProductController::class, 'saveStorePrices'])->name('products.store-prices')->middleware('can:products.update');
    });
    Route::middleware('can:taxonomies.manage')->group(function () {
        Route::post('categories/reorder', [CategoryController::class, 'reorder'])->name('categories.reorder');
        Route::get('categories/export', [CategoryController::class, 'export'])->name('categories.export');
        Route::resource('categories', CategoryController::class)->except(['show']);
        Route::get('brands/export', [BrandController::class, 'export'])->name('brands.export');
        Route::resource('brands', BrandController::class)->except(['show']);
        Route::get('units', [UnitController::class, 'index'])->name('units.index');
        Route::post('units', [UnitController::class, 'store'])->name('units.store');
        Route::put('units/{unit}', [UnitController::class, 'update'])->name('units.update');
        Route::delete('units/{unit}', [UnitController::class, 'destroy'])->name('units.destroy');
        Route::post('unit-categories', [UnitController::class, 'storeCategory'])->name('unit-categories.store');
        Route::resource('tax-rules', TaxRuleController::class)->only(['index', 'store', 'update', 'destroy']);
    });
    Route::middleware('can:labels.print')->group(function () {
        Route::get('labels', [LabelController::class, 'index'])->name('labels.index');
        Route::post('labels/print', [LabelController::class, 'print'])->name('labels.print');
    });

    // ---- Stock (M5-M10) -------------------------------------------------------------
    Route::middleware('can:products.view')->group(function () {
        Route::get('available-stock', [AvailableStockController::class, 'index'])->name('available-stock.index');
        Route::get('available-stock/export', [AvailableStockController::class, 'export'])->name('available-stock.export');
        Route::patch('available-stock/{level}/reorder', [AvailableStockController::class, 'updateReorder'])->name('available-stock.reorder')->middleware('can:products.update');
        Route::get('stock-activity', [StockActivityController::class, 'index'])->name('stock-activity.index');
        Route::get('stock-activity/export', [StockActivityController::class, 'export'])->name('stock-activity.export');
        Route::get('low-stock', [AlertController::class, 'lowStock'])->name('alerts.low-stock');
        Route::get('low-stock/export', [AlertController::class, 'lowStockExport'])->name('alerts.low-stock.export');
        Route::get('oversold', [AlertController::class, 'oversold'])->name('alerts.oversold');
        Route::get('oversold/export', [AlertController::class, 'oversoldExport'])->name('alerts.oversold.export');
        Route::post('reorder-all', [AlertController::class, 'reorderAll'])->name('alerts.reorder-all')->middleware('can:purchases.create');
        Route::get('batches', [BatchController::class, 'index'])->name('batches.index');
        Route::get('batches/export', [BatchController::class, 'export'])->name('batches.export');
        Route::post('batches/{batch}/archive', [BatchController::class, 'archive'])->name('batches.archive')->middleware('can:products.delete_batch');
        Route::get('batches/lookup', [BatchController::class, 'lookup'])->name('batches.lookup');
    });

    Route::middleware('can:products.adjust_stock')->group(function () {
        Route::get('adjustments/export', [AdjustmentController::class, 'export'])->name('adjustments.export');
        Route::get('adjustments/import', [AdjustmentController::class, 'importForm'])->name('adjustments.import');
        Route::post('adjustments/import', [AdjustmentController::class, 'import']);
        Route::resource('adjustments', AdjustmentController::class);
        Route::post('adjustments/{adjustment}/post', [AdjustmentController::class, 'post'])->name('adjustments.post');
        Route::resource('adjustment-reasons', AdjustmentReasonController::class)->only(['index', 'store', 'update', 'destroy']);
    });

    Route::middleware('can:stock_takes.create')->group(function () {
        Route::get('stock-takes/export', [StockTakeController::class, 'export'])->name('stock-takes.export');
        Route::resource('stock-takes', StockTakeController::class)->except(['edit']);
        Route::get('stock-takes/{stock_take}/print', [StockTakeController::class, 'print'])->name('stock-takes.print');
        Route::get('stock-takes/{stock_take}/sheet', [StockTakeController::class, 'exportSheet'])->name('stock-takes.sheet');
        Route::post('stock-takes/{stock_take}/import', [StockTakeController::class, 'importCounts'])->name('stock-takes.import');
        Route::post('stock-takes/{stock_take}/cancel', [StockTakeController::class, 'cancel'])->name('stock-takes.cancel');
        Route::post('stock-takes/{stock_take}/post', [StockTakeController::class, 'post'])->name('stock-takes.post')->middleware('can:stock_takes.post');
    });

    Route::middleware('can:products.view')->group(function () {
        Route::get('transfers/export', [TransferController::class, 'export'])->name('transfers.export');
        Route::resource('transfers', TransferController::class);
        Route::post('transfers/{transfer}/approve', [TransferController::class, 'approve'])->name('transfers.approve')->middleware('can:products.transfer_stock');
        Route::post('transfers/{transfer}/dispatch', [TransferController::class, 'dispatch'])->name('transfers.dispatch')->middleware('can:products.transfer_stock');
        Route::get('transfers/{transfer}/receive', [TransferController::class, 'receiveForm'])->name('transfers.receive')->middleware('can:transfers.receive');
        Route::post('transfers/{transfer}/receive', [TransferController::class, 'receive'])->middleware('can:transfers.receive');
        Route::post('transfers/{transfer}/cancel', [TransferController::class, 'cancel'])->name('transfers.cancel')->middleware('can:products.transfer_stock');
    });

    // ---- Procurement (M11-M14) ------------------------------------------------------
    Route::middleware('can:suppliers.view')->group(function () {
        Route::get('suppliers/export', [SupplierController::class, 'export'])->name('suppliers.export');
        Route::resource('suppliers', SupplierController::class)
            ->middlewareFor(['create', 'store'], 'can:suppliers.create')
            ->middlewareFor(['edit', 'update'], 'can:suppliers.update')
            ->middlewareFor('destroy', 'can:suppliers.delete');
        Route::get('suppliers/{supplier}/statement', [SupplierController::class, 'statement'])->name('suppliers.statement');
    });
    Route::middleware('can:purchases.view')->group(function () {
        Route::get('purchases/export', [PurchaseController::class, 'export'])->name('purchases.export');
        Route::resource('purchases', PurchaseController::class)
            ->middlewareFor(['create', 'store'], 'can:purchases.create')
            ->middlewareFor(['edit', 'update'], 'can:purchases.update')
            ->middlewareFor('destroy', 'can:purchases.delete');
        Route::post('purchases/{purchase}/submit', [PurchaseController::class, 'submit'])->name('purchases.submit')->middleware('can:purchases.update');
        Route::get('purchases/{purchase}/receive', [PurchaseController::class, 'receiveForm'])->name('purchases.receive')->middleware('can:purchases.receive');
        Route::post('purchases/{purchase}/receive', [PurchaseController::class, 'receive'])->middleware('can:purchases.receive');
        Route::post('purchases/{purchase}/cancel', [PurchaseController::class, 'cancel'])->name('purchases.cancel')->middleware('can:purchases.update');
        Route::get('purchases/{purchase}/print', [PurchaseController::class, 'print'])->name('purchases.print');
    });
    Route::middleware('can:purchase_returns.manage')->group(function () {
        Route::get('purchase-returns/export', [PurchaseReturnController::class, 'export'])->name('purchase-returns.export');
        Route::resource('purchase-returns', PurchaseReturnController::class)->except(['edit', 'update']);
        Route::post('purchase-returns/{purchase_return}/post', [PurchaseReturnController::class, 'post'])->name('purchase-returns.post');
    });
    Route::middleware('can:purchases.view')->group(function () {
        Route::get('supplier-payments/export', [SupplierPaymentController::class, 'export'])->name('supplier-payments.export');
        Route::get('supplier-payments/open-purchases/{supplier}', [SupplierPaymentController::class, 'openPurchases'])->name('supplier-payments.open-purchases');
        Route::resource('supplier-payments', SupplierPaymentController::class)->only(['index', 'create', 'store', 'show'])
            ->middlewareFor(['create', 'store'], 'can:supplier_payments.create');
        Route::post('supplier-payments/{supplier_payment}/void', [SupplierPaymentController::class, 'void'])->name('supplier-payments.void')->middleware('can:supplier_payments.void');
    });

    // ---- Sales and refunds (M15) ----------------------------------------------------
    Route::middleware('can:sales.view')->group(function () {
        Route::get('sales/export', [SaleController::class, 'export'])->name('sales.export');
        Route::resource('sales', SaleController::class)->only(['index', 'create', 'store', 'show']);
        Route::resource('refunds', RefundController::class)->only(['index', 'create', 'store', 'show']);
        Route::post('refunds/{refund}/void', [RefundController::class, 'void'])->name('refunds.void')->middleware('can:returns.void');
        Route::resource('return-reasons', ReturnReasonController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('can:settings.manage');
    });

    // ---- Reports (M16) --------------------------------------------------------------
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('{report}', [ReportController::class, 'show'])->name('show')
            ->where('report', 'valuation|low-stock|oversold|stock-activity|batches|sales-by-product|sales-by-category|top-suppliers|supplier-statement|stock-ageing|dead-stock|abc-analysis|inventory-turnover|shrinkage|transfer-ageing|stock-take-variance');
    });

    // ---- Administration (M1, M17, roles, users) -------------------------------------
    Route::middleware('can:stores.manage')->group(function () {
        Route::get('stores/export', [StoreController::class, 'export'])->name('stores.export');
        Route::resource('stores', StoreController::class)->except(['show']);
        Route::post('stores/{store}/default', [StoreController::class, 'setDefault'])->name('stores.default');
        Route::post('stores/{store}/toggle', [StoreController::class, 'toggle'])->name('stores.toggle');
    });
    Route::middleware('can:users.manage')->group(function () {
        Route::resource('users', UserController::class)->except(['show']);
        Route::resource('roles', RoleController::class)->except(['show']);
    });
    Route::middleware('can:settings.manage')->group(function () {
        Route::get('settings', [SettingsController::class, 'index'])->name('settings.index');
        Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
        Route::post('settings/check-updates', [SettingsController::class, 'checkUpdates'])->name('settings.check-updates');
    });
    Route::get('audit-log', [AuditLogController::class, 'index'])->name('audit-log.index')->middleware('can:audit.view');
});
