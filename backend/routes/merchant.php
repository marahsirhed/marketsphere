<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use App\Http\Middleware\AccountAuth;

Route::get('/merchant/store', function (Request $request) {
    $account = $request->attributes->get('account');

    $store = DB::selectOne(
        'SELECT id, name, slug, currency
         FROM stores
         WHERE id = ? AND tenant_id = ?',
        [$account->store_id, $account->tenant_id]
    );

    return response()->json($store);
})->middleware(AccountAuth::class . ':merchant');

Route::middleware(AccountAuth::class . ':merchant')
    ->prefix('merchant')
    ->group(function () {
        $controller = \App\Http\Controllers\MerchantProductController::class;

        Route::get('/products', [$controller, 'index']);
        Route::get('/products/{id}', [$controller, 'show'])->whereNumber('id');
        Route::post('/products', [$controller, 'store']);
        Route::patch('/products/{id}', [$controller, 'update'])->whereNumber('id');
        Route::patch('/products/{id}/stock', [$controller, 'stock'])->whereNumber('id');
    });

Route::get(
    '/merchant/dashboard',
    [\App\Http\Controllers\MerchantDashboardController::class, 'index']
)->middleware(AccountAuth::class . ':merchant');
