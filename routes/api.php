<?php

use App\Http\Controllers\Api\AdminAuthController;
use App\Http\Controllers\Api\PelangganController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->group(function () {
    Route::post('/login', [AdminAuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AdminAuthController::class, 'me']);
        Route::post('/logout', [AdminAuthController::class, 'logout']);
    });
});
Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('pelanggan', PelangganController::class);
});
