<?php

use App\Http\Controllers\Api\AdminAuthController;
use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\DetailProdukController;
use App\Http\Controllers\Api\DetailTransaksiController;
use App\Http\Controllers\Api\PelangganAuthController;
use App\Http\Controllers\Api\PelangganController;
use App\Http\Controllers\Api\ProdukController;
use App\Http\Controllers\Api\TransaksiController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->group(function () {
    Route::post('/login', [AdminAuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AdminAuthController::class, 'me']);
        Route::post('/logout', [AdminAuthController::class, 'logout']);
    });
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
    Route::post('/checkout', [TransaksiController::class, 'checkout']);
    Route::get('/riwayat-transaksi', [TransaksiController::class, 'riwayat']);
    Route::get('/riwayat-transaksi/{id}', [TransaksiController::class, 'riwayatDetail']);
});
Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('transaksi', TransaksiController::class);
});
Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('detail-transaksi', DetailTransaksiController::class);
});
Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('produk', ProdukController::class);
});
Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('detail-produk', DetailProdukController::class);
});
Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('admin', AdminController::class);
});
