<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DetailProduk;
use App\Models\DetailTransaksi;
use App\Models\Transaksi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DetailTransaksiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = DetailTransaksi::with(['transaksi', 'detailProduk.produk'])
            ->orderByDesc('id_detail_transaksi');

        if ($request->filled('id_transaksi')) {
            $query->where('id_transaksi', $request->integer('id_transaksi'));
        }

        return response()->json([
            'success' => true,
            'data' => $query->get(),
        ], 200);
    }

    public function show(string $id): JsonResponse
    {
        $detail = DetailTransaksi::with(['transaksi', 'detailProduk.produk'])->find($id);

        if (! $detail) {
            return response()->json([
                'success' => false,
                'message' => 'Detail transaksi tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $detail,
        ], 200);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id_transaksi' => ['required', 'integer', 'exists:tb_transaksi,id_transaksi'],
            'id_detail' => ['required', 'integer', 'exists:tb_detail_produk,id_detail'],
            'jumlah_beli' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $detail = DB::transaction(function () use ($validated) {
                $transaksi = Transaksi::where('id_transaksi', $validated['id_transaksi'])
                    ->lockForUpdate()
                    ->firstOrFail();

                $detailProduk = DetailProduk::with('produk')
                    ->where('id_detail', $validated['id_detail'])
                    ->lockForUpdate()
                    ->firstOrFail();

                $jumlahBeli = (int) $validated['jumlah_beli'];

                if ($this->isStockReserved($transaksi->status_transaksi)) {
                    if ($detailProduk->stok < $jumlahBeli) {
                        throw ValidationException::withMessages([
                            'jumlah_beli' => ["Stok detail produk tidak mencukupi (sisa {$detailProduk->stok})."],
                        ]);
                    }
                    $detailProduk->decrement('stok', $jumlahBeli);
                }

                $subtotal = $this->resolveHargaSatuan($detailProduk) * $jumlahBeli;

                $detail = DetailTransaksi::create([
                    'id_transaksi' => $transaksi->id_transaksi,
                    'id_detail' => $detailProduk->id_detail,
                    'jumlah_beli' => $jumlahBeli,
                    'subtotal' => $subtotal,
                ]);

                $this->recalculateTotal($transaksi);

                return $detail->load(['transaksi', 'detailProduk.produk']);
            });
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi stok gagal.',
                'errors' => $e->errors(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail transaksi berhasil ditambahkan.',
            'data' => $detail,
        ], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'id_detail' => ['sometimes', 'required', 'integer', 'exists:tb_detail_produk,id_detail'],
            'jumlah_beli' => ['sometimes', 'required', 'integer', 'min:1'],
        ]);

        try {
            $detail = DB::transaction(function () use ($validated, $id) {
                $detail = DetailTransaksi::where('id_detail_transaksi', $id)
                    ->lockForUpdate()
                    ->first();

                if (! $detail) {
                    return null;
                }

                $transaksi = Transaksi::where('id_transaksi', $detail->id_transaksi)
                    ->lockForUpdate()
                    ->firstOrFail();

                $oldDetailId = (int) $detail->id_detail;
                $oldQty = (int) $detail->jumlah_beli;
                $newDetailId = (int) ($validated['id_detail'] ?? $oldDetailId);
                $newQty = (int) ($validated['jumlah_beli'] ?? $oldQty);

                if ($this->isStockReserved($transaksi->status_transaksi)) {
                    if ($oldDetailId === $newDetailId) {
                        $produk = DetailProduk::where('id_detail', $oldDetailId)
                            ->lockForUpdate()
                            ->firstOrFail();
                        $selisih = $newQty - $oldQty;

                        if ($selisih > 0) {
                            if ($produk->stok < $selisih) {
                                throw ValidationException::withMessages([
                                    'jumlah_beli' => ["Stok tidak mencukupi untuk penambahan (sisa {$produk->stok})."],
                                ]);
                            }
                            $produk->decrement('stok', $selisih);
                        } elseif ($selisih < 0) {
                            $produk->increment('stok', abs($selisih));
                        }
                    } else {
                        $oldProduk = DetailProduk::where('id_detail', $oldDetailId)
                            ->lockForUpdate()
                            ->first();
                        if ($oldProduk) {
                            $oldProduk->increment('stok', $oldQty);
                        }

                        $newProduk = DetailProduk::where('id_detail', $newDetailId)
                            ->lockForUpdate()
                            ->firstOrFail();
                        if ($newProduk->stok < $newQty) {
                            throw ValidationException::withMessages([
                                'id_detail' => ["Stok produk baru tidak mencukupi (sisa {$newProduk->stok})."],
                            ]);
                        }
                        $newProduk->decrement('stok', $newQty);
                    }
                }

                $produkAktif = DetailProduk::with('produk')
                    ->where('id_detail', $newDetailId)
                    ->lockForUpdate()
                    ->firstOrFail();
                $subtotal = $this->resolveHargaSatuan($produkAktif) * $newQty;

                $detail->update([
                    'id_detail' => $newDetailId,
                    'jumlah_beli' => $newQty,
                    'subtotal' => $subtotal,
                ]);

                $this->recalculateTotal($transaksi);

                return $detail->fresh(['transaksi', 'detailProduk.produk']);
            });
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak dapat mengubah detail transaksi.',
                'errors' => $e->errors(),
            ], 422);
        }

        if (! $detail) {
            return response()->json([
                'success' => false,
                'message' => 'Detail transaksi tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail transaksi berhasil diperbarui.',
            'data' => $detail,
        ], 200);
    }

    public function destroy(string $id): JsonResponse
    {
        $deleted = DB::transaction(function () use ($id) {
            $detail = DetailTransaksi::where('id_detail_transaksi', $id)
                ->lockForUpdate()
                ->first();

            if (! $detail) {
                return false;
            }

            $transaksi = Transaksi::where('id_transaksi', $detail->id_transaksi)
                ->lockForUpdate()
                ->first();

            if ($transaksi && $this->isStockReserved($transaksi->status_transaksi)) {
                $produk = DetailProduk::where('id_detail', $detail->id_detail)
                    ->lockForUpdate()
                    ->first();

                if ($produk) {
                    $produk->increment('stok', $detail->jumlah_beli);
                }
            }

            $detail->delete();

            if ($transaksi) {
                $this->recalculateTotal($transaksi);
            }

            return true;
        });

        if (! $deleted) {
            return response()->json([
                'success' => false,
                'message' => 'Detail transaksi tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail transaksi berhasil dihapus.',
        ], 200);
    }

    private function isStockReserved(?string $status): bool
    {
        return in_array(strtolower(trim((string) $status)), ['pending', 'proses', 'selesai'], true);
    }

    private function resolveHargaSatuan(DetailProduk $detailProduk): float
    {
        $produk = $detailProduk->produk;

        return (float) (
            $produk?->harga_produk
            ?? $produk?->harga
            ?? $produk?->harga_satuan
            ?? $detailProduk->harga
            ?? 0
        );
    }

    private function recalculateTotal(Transaksi $transaksi): void
    {
        $total = DetailTransaksi::where('id_transaksi', $transaksi->id_transaksi)->sum('subtotal');
        $transaksi->update(['total_bayar' => $total]);
    }
}
