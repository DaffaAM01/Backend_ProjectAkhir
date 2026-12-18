<?php

<<<<<<< HEAD
<<<<<<< HEAD
use App\Http\Controllers\Api\AdminAuthController;
use App\Http\Controllers\Api\DetailProdukController;
<<<<<<< HEAD
use App\Http\Controllers\Api\ProdukController;
=======
>>>>>>> fitur/crud-detail-produk
=======
use App\Http\Controllers\Api\AdminAuthController;
use App\Http\Controllers\Api\PelangganController;
>>>>>>> fitur/crud-pelanggan
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->group(function () {
    Route::post('/login', [AdminAuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AdminAuthController::class, 'me']);
        Route::post('/logout', [AdminAuthController::class, 'logout']);
    });
});
<<<<<<< HEAD

Route::middleware('auth:sanctum')->group(function () {
<<<<<<< HEAD
    Route::apiResource('produk', ProdukController::class);
=======
>>>>>>> fitur/crud-detail-produk
    Route::apiResource('detail-produk', DetailProdukController::class);
});
=======
use App\Http\Controllers\Api\PelangganAuthController;
use Illuminate\Support\Facades\Route;

Route::prefix('pelanggan')->group(function () {
    Route::post('/register', [PelangganAuthController::class, 'register']);
    Route::post('/login', [PelangganAuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [PelangganAuthController::class, 'me']);
        Route::post('/logout', [PelangganAuthController::class, 'logout']);
    });
});
>>>>>>> fitur/login-pelanggan
=======
Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('pelanggan', PelangganController::class);
});
>>>>>>> fitur/crud-pelanggan
