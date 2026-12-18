<?php

use App\Http\Controllers\Api\AdminAuthController;
use App\Http\Controllers\Api\DetailProdukController;
use App\Http\Controllers\Api\PelangganController;
use App\Http\Controllers\Api\PelangganAuthController;
use App\Http\Controllers\Api\TransaksiController;

use Illuminate\Support\Facades\Route;

Route::prefix('admin')->group(function () {
    Route::post('/login', [AdminAuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AdminAuthController::class, 'me']);
        Route::post('/logout', [AdminAuthController::class, 'logout']);
    });
});
Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('detail-produk', DetailProdukController::class);
});
Route::prefix('pelanggan')->group(function () {
    Route::post('/register', [PelangganAuthController::class, 'register']);
    Route::post('/login', [PelangganAuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [PelangganAuthController::class, 'me']);
        Route::post('/logout', [PelangganAuthController::class, 'logout']);
    });
});
Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('pelanggan', PelangganController::class);
});
Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('transaksi', TransaksiController::class);
});
