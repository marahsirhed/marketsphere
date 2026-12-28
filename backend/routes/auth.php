<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\SessionController;

Route::post('/auth/register', [AuthController::class, 'register'])
    ->middleware('throttle:10,1');

Route::post('/auth/login', [SessionController::class, 'login'])
    ->middleware('throttle:10,1');

Route::post('/auth/logout', [SessionController::class, 'logout']);
