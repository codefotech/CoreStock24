<?php

use App\Http\Controllers\Api\V1\ProductApiController;
use App\Http\Controllers\Api\V1\RefundApiController;
use App\Http\Controllers\Api\V1\SaleApiController;
use App\Http\Controllers\Api\V1\StockApiController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| CoreStock24 REST API (v1)
|--------------------------------------------------------------------------
| Authenticate with a Sanctum personal access token: "Authorization: Bearer <token>".
| Tokens are created from Admin -> Users -> API token.
| Any sales channel (CorePOS24, e-commerce) posts sales and refunds here so stock
| flows through the same ledger rules as the web screens.
*/

Route::prefix('v1')->middleware('auth:sanctum')->group(function () {
    Route::get('products', [ProductApiController::class, 'index']);
    Route::get('products/{product}', [ProductApiController::class, 'show']);
    Route::get('products/lookup/{code}', [ProductApiController::class, 'lookup']);   // by SKU or barcode

    Route::get('stock-levels', [StockApiController::class, 'levels']);
    Route::get('stock-movements', [StockApiController::class, 'movements']);
    Route::get('batches', [StockApiController::class, 'batches']);

    Route::post('sales', [SaleApiController::class, 'store']);
    Route::get('sales/{sale}', [SaleApiController::class, 'show']);
    Route::post('refunds', [RefundApiController::class, 'store']);
});
