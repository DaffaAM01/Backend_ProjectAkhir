<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Produk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProdukController extends Controller
{
    public function index(): JsonResponse
    {
        $produk = Produk::with('detailProduk')
            ->orderByDesc('id_produk')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $produk,
        ], 200);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nama_produk' => ['required', 'string', 'max:255'],
            'harga_produk' => ['required', 'numeric', 'min:0'],
        ]);

        $produk = Produk::create([
            'nama_produk' => $validated['nama_produk'],
            'harga_produk' => $validated['harga_produk'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Produk berhasil ditambahkan.',
            'data' => $produk->load('detailProduk'),
        ], 201);
    }

    public function show(string $id): JsonResponse
    {
        $produk = Produk::with('detailProduk')->find($id);

        if (! $produk) {
            return response()->json([
                'success' => false,
                'message' => 'Produk tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $produk,
        ], 200);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $produk = Produk::find($id);

        if (! $produk) {
            return response()->json([
                'success' => false,
                'message' => 'Produk tidak ditemukan.',
            ], 404);
        }

        $validated = $request->validate([
            'nama_produk' => ['sometimes', 'required', 'string', 'max:255'],
            'harga_produk' => ['sometimes', 'required', 'numeric', 'min:0'],
        ]);

        $produk->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Produk berhasil diperbarui.',
            'data' => $produk->fresh(['detailProduk']),
        ], 200);
    }

    public function destroy(string $id): JsonResponse
    {
        $produk = Produk::find($id);

        if (! $produk) {
            return response()->json([
                'success' => false,
                'message' => 'Produk tidak ditemukan.',
            ], 404);
        }

        $produk->delete();

        return response()->json([
            'success' => true,
            'message' => 'Produk berhasil dihapus.',
        ], 200);
    }
}