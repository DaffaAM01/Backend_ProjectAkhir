<?php

use App\Http\Controllers\Api\AdminAuthController;
use App\Http\Controllers\Api\DetailProdukController;
use App\Http\Controllers\Api\ProdukController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->group(function () {
    Route::post('/login', [AdminAuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AdminAuthController::class, 'me']);
        Route::post('/logout', [AdminAuthController::class, 'logout']);
    });
});

Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('produk', ProdukController::class);
    Route::apiResource('detail-produk', DetailProdukController::class);
});
