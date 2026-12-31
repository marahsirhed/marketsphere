<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

Route::get('/health', function () {
    DB::selectOne('SELECT 1 AS ok');
    Redis::connection()->ping();

    return response()->json([
        'status' => 'ok',
        'database' => 'connected',
        'redis' => 'connected'
    ]);
});

require __DIR__.'/auth.php';
require __DIR__.'/merchant.php';
require __DIR__.'/shopper.php';

require __DIR__.'/admin.php';
