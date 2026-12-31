<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AdminController;
use App\Http\Middleware\AccountAuth;

Route::middleware(AccountAuth::class . ':admin')
    ->prefix('admin')
    ->group(function () {
        Route::get('/health', [AdminController::class, 'health']);
        Route::get('/stores', [AdminController::class, 'stores']);
        Route::get('/users', [AdminController::class, 'users']);
    });
