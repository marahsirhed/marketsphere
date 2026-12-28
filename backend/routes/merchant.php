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
