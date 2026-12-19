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

// Auth Admin
Route::prefix('admin')->group(function () {
    Route::post('/login', [AdminAuthController::class, 'login']);

    Route::middleware(['auth:sanctum', 'abilities:role:admin'])->group(function () {
        Route::get('/me', [AdminAuthController::class, 'me']);
        Route::post('/logout', [AdminAuthController::class, 'logout']);
    });
});

// Auth Pelanggan
Route::prefix('pelanggan')->group(function () {
    Route::post('/register', [PelangganAuthController::class, 'register']);
    Route::post('/login', [PelangganAuthController::class, 'login']);

    Route::middleware(['auth:sanctum', 'abilities:role:pelanggan'])->group(function () {
        Route::get('/me', [PelangganAuthController::class, 'me']);
        Route::post('/logout', [PelangganAuthController::class, 'logout']);
    });
});

// Katalog publik (opsional: hapus dari sini jika ingin wajib login)
Route::apiResource('produk', ProdukController::class)->only(['index', 'show']);
Route::apiResource('detail-produk', DetailProdukController::class)->only(['index', 'show']);

// Endpoint khusus Pelanggan
Route::middleware(['auth:sanctum', 'abilities:role:pelanggan'])->group(function () {
    Route::post('/checkout', [TransaksiController::class, 'checkout']);
    Route::get('/riwayat-transaksi', [TransaksiController::class, 'riwayat']);
    Route::get('/riwayat-transaksi/{id}', [TransaksiController::class, 'riwayatDetail']);
});

// Endpoint khusus Admin
Route::middleware(['auth:sanctum', 'abilities:role:admin'])->group(function () {
    Route::apiResource('pelanggan', PelangganController::class);
    Route::apiResource('transaksi', TransaksiController::class);
    Route::apiResource('detail-transaksi', DetailTransaksiController::class);
    Route::apiResource('produk', ProdukController::class)->except(['index', 'show']);
    Route::apiResource('detail-produk', DetailProdukController::class)->except(['index', 'show']);
    Route::apiResource('admin', AdminController::class);
});
