<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ShopperCatalogController;

Route::get('/search/products',
    [ShopperCatalogController::class, 'globalProducts']);

Route::get('/search/stores',
    [ShopperCatalogController::class, 'searchStores']);

Route::get('/stores',
    [ShopperCatalogController::class, 'stores']);

Route::get('/stores/{slug}',
    [ShopperCatalogController::class, 'store']);

Route::get('/stores/{slug}/products',
    [ShopperCatalogController::class, 'products']);

Route::get('/stores/{slug}/products/{id}',
    [ShopperCatalogController::class, 'show'])
    ->whereNumber('id');

Route::middleware(
    \App\Http\Middleware\AccountAuth::class . ':shopper'
)->prefix('cart')->group(function () {

    $controller = \App\Http\Controllers\ShopperCartController::class;

    Route::get('/items', [$controller, 'index']);
    Route::delete('/', [$controller, 'clear']);
    Route::post('/items', [$controller, 'add']);

    Route::patch('/items/{id}', [$controller, 'update'])
        ->whereNumber('id');

    Route::delete('/items/{id}', [$controller, 'remove'])
        ->whereNumber('id');
});

Route::post('/checkout', [
    \App\Http\Controllers\ShopperCheckoutController::class,
    'checkout'
])->middleware(
    \App\Http\Middleware\AccountAuth::class . ':shopper'
);

Route::middleware(
    \App\Http\Middleware\AccountAuth::class . ':shopper'
)->group(function () {

    $controller = \App\Http\Controllers\ShopperOrderController::class;

    Route::get('/orders', [$controller, 'index']);
    Route::get('/orders/{id}', [$controller, 'show'])
        ->whereNumber('id');
});
