<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DetailProduk;
use App\Models\DetailTransaksi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DetailProdukController extends Controller
{
    public function index(): JsonResponse
    {
        $detail = DetailProduk::with('produk')
            ->orderByDesc('id_detail')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $detail,
        ], 200);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id_produk' => ['required', 'integer', 'exists:tb_produk,id_produk'],
            'kategori' => ['nullable', 'string', 'max:100'],
            'kategori' => ['nullable', 'string', 'max:50'],
            'deskripsi' => ['nullable', 'string'],
            'foto_produk' => ['nullable', 'string', 'max:255'],
            'stok' => ['required', 'integer', 'min:0'],
        ]);

        $detail = DB::transaction(function () use ($validated) {
            $sudahAda = DetailProduk::where('id_produk', $validated['id_produk'])
                ->lockForUpdate()
                ->exists();

            if ($sudahAda) {
                return null;
            }

            return DetailProduk::create([
                'id_produk' => $validated['id_produk'],
                'kategori' => $validated['kategori'] ?? null,
                'deskripsi' => $validated['deskripsi'] ?? null,
                'foto_produk' => $validated['foto_produk'] ?? null,
                'stok' => (int) $validated['stok'],
            ]);
        });

        if (! $detail) {
            return response()->json([
                'success' => false,
                'message' => 'Detail produk untuk produk ini sudah ada. Gunakan endpoint update untuk mengubahnya.',
            ], 409);
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail produk berhasil ditambahkan.',
            'data' => $detail->load('produk'),
        ], 201);
    }

    public function show(string $id): JsonResponse
    {
        $detail = DetailProduk::with('produk')->find($id);

        if (! $detail) {
            return response()->json([
                'success' => false,
                'message' => 'Detail produk tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $detail,
        ], 200);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $detail = DetailProduk::find($id);

        if (! $detail) {
            return response()->json([
                'success' => false,
                'message' => 'Detail produk tidak ditemukan.',
            ], 404);
        }

        $validated = $request->validate([
            'kategori' => ['nullable', 'string', 'max:50'],
            'deskripsi' => ['nullable', 'string'],
            'foto_produk' => ['nullable', 'string', 'max:255'],
            'stok' => ['sometimes', 'required', 'integer', 'min:0'],
        ]);

        $detail->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Detail produk berhasil diperbarui.',
            'data' => $detail->fresh('produk'),
        ], 200);
    }

    public function destroy(string $id): JsonResponse
    {
        $detail = DetailProduk::find($id);

        if (! $detail) {
            return response()->json([
                'success' => false,
                'message' => 'Detail produk tidak ditemukan.',
            ], 404);
        }

        $dipakaiTransaksi = DetailTransaksi::where('id_detail', $detail->id_detail)->exists();
        if ($dipakaiTransaksi) {
            return response()->json([
                'success' => false,
                'message' => 'Detail produk tidak dapat dihapus karena sudah dipakai pada transaksi.',
            ], 409);
        }

        $detail->delete();

        return response()->json([
            'success' => true,
            'message' => 'Detail produk berhasil dihapus.',
        ], 200);
    }
}
