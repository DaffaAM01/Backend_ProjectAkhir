<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DetailProduk;
use App\Models\Produk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProdukController extends Controller
{
    public function index(): JsonResponse
    {
        $produk = Produk::with('detailProduk')->orderByDesc('id_produk')->get();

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
            'kategori' => ['nullable', 'string', 'max:100'],
            'deskripsi' => ['nullable', 'string'],
            'stok' => ['nullable', 'integer', 'min:0'],
        ]);

        $produk = DB::transaction(function () use ($validated) {
            $produk = Produk::create([
                'nama_produk' => $validated['nama_produk'],
                'harga_produk' => $validated['harga_produk'],
            ]);

            DetailProduk::create([
                'id_produk' => $produk->id_produk,
                'kategori' => $validated['kategori'] ?? null,
                'deskripsi' => $validated['deskripsi'] ?? null,
                'foto_produk' => null,
                'stok' => $validated['stok'] ?? 0,
            ]);

            return $produk->load('detailProduk');
        });

        return response()->json([
            'success' => true,
            'message' => 'Produk berhasil ditambahkan.',
            'data' => $produk,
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
        $produk = Produk::with('detailProduk')->find($id);

        if (! $produk) {
            return response()->json([
                'success' => false,
                'message' => 'Produk tidak ditemukan.',
            ], 404);
        }

        $validated = $request->validate([
            'nama_produk' => ['sometimes', 'required', 'string', 'max:255'],
            'harga_produk' => ['sometimes', 'required', 'numeric', 'min:0'],
            'kategori' => ['nullable', 'string', 'max:100'],
            'deskripsi' => ['nullable', 'string'],
            'stok' => ['nullable', 'integer', 'min:0'],
        ]);

        DB::transaction(function () use ($produk, $validated) {
            $produkUpdate = [];
            if (array_key_exists('nama_produk', $validated)) {
                $produkUpdate['nama_produk'] = $validated['nama_produk'];
            }
            if (array_key_exists('harga_produk', $validated)) {
                $produkUpdate['harga_produk'] = $validated['harga_produk'];
            }
            if (! empty($produkUpdate)) {
                $produk->update($produkUpdate);
            }

            $detail = $produk->detailProduk()->first();
            if ($detail) {
                $detailUpdate = [];
                foreach (['kategori', 'deskripsi', 'stok'] as $field) {
                    if (array_key_exists($field, $validated)) {
                        $detailUpdate[$field] = $validated[$field];
                    }
                }
                if (! empty($detailUpdate)) {
                    $detail->update($detailUpdate);
                }
            } elseif (
                array_key_exists('kategori', $validated) ||
                array_key_exists('deskripsi', $validated) ||
                array_key_exists('stok', $validated)
            ) {
                DetailProduk::create([
                    'id_produk' => $produk->id_produk,
                    'kategori' => $validated['kategori'] ?? null,
                    'deskripsi' => $validated['deskripsi'] ?? null,
                    'foto_produk' => null,
                    'stok' => $validated['stok'] ?? 0,
                ]);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Produk berhasil diperbarui.',
            'data' => $produk->fresh(['detailProduk']),
        ], 200);
    }

    public function destroy(string $id): JsonResponse
    {
        $produk = Produk::with('detailProduk')->find($id);

        if (! $produk) {
            return response()->json([
                'success' => false,
                'message' => 'Produk tidak ditemukan.',
            ], 404);
        }

        DB::transaction(function () use ($produk) {
            $produk->detailProduk()->delete();
            $produk->delete();
        });

        return response()->json([
            'success' => true,
            'message' => 'Produk berhasil dihapus.',
        ], 200);
    }
}