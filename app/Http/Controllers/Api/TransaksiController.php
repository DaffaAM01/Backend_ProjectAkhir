<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DetailProduk;
use App\Models\DetailTransaksi;
use App\Models\Transaksi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TransaksiController extends Controller
{
    public function index(): JsonResponse
    {
        $data = Transaksi::with(['pelanggan', 'admin', 'detailTransaksi.detailProduk.produk'])
            ->orderByDesc('id_transaksi')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $data,
        ], 200);
    }

    public function show(string $id): JsonResponse
    {
        $transaksi = Transaksi::with(['pelanggan', 'admin', 'detailTransaksi.detailProduk.produk'])
            ->find($id);

        if (! $transaksi) {
            return response()->json([
                'success' => false,
                'message' => 'Transaksi tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $transaksi,
        ], 200);
    }

    public function store(Request $request): JsonResponse
    {
        $request->merge([
            'status_transaksi' => $request->filled('status_transaksi')
                ? strtolower((string) $request->input('status_transaksi'))
                : 'pending',
        ]);

        $validated = $request->validate([
            'id_pelanggan' => ['required', 'integer', 'exists:tb_pelanggan,id_pelanggan'],
            'id_admin' => ['nullable', 'integer', 'exists:tb_admin,id_admin'],
            'tanggal_transaksi' => ['nullable', 'date'],
            'status_transaksi' => ['required', Rule::in(['pending', 'proses', 'selesai', 'batal'])],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id_detail' => ['required', 'integer', 'exists:tb_detail_produk,id_detail'],
            'items.*.jumlah_beli' => ['required', 'integer', 'min:1'],
        ]);

        $status = $validated['status_transaksi'];

        try {
            $transaksi = DB::transaction(function () use ($validated, $status, $request) {
                $adminId = $validated['id_admin'] ?? $request->user()?->id_admin;
                $totalBayar = 0;
                $rowsDetail = [];

                foreach ($validated['items'] as $item) {
                    $detailProduk = DetailProduk::with('produk')
                        ->where('id_detail', $item['id_detail'])
                        ->lockForUpdate()
                        ->firstOrFail();

                    $jumlahBeli = (int) $item['jumlah_beli'];

                    if ($this->isStockReserved($status)) {
                        if ($detailProduk->stok < $jumlahBeli) {
                            throw ValidationException::withMessages([
                                'items' => ["Stok detail produk ID {$detailProduk->id_detail} tidak mencukupi (sisa {$detailProduk->stok})."],
                            ]);
                        }
                        $detailProduk->decrement('stok', $jumlahBeli);
                    }

                    $hargaSatuan = $this->resolveHargaSatuan($detailProduk);
                    $subtotal = $hargaSatuan * $jumlahBeli;
                    $totalBayar += $subtotal;

                    $rowsDetail[] = [
                        'id_detail' => $detailProduk->id_detail,
                        'jumlah_beli' => $jumlahBeli,
                        'subtotal' => $subtotal,
                    ];
                }

                $transaksi = Transaksi::create([
                    'id_pelanggan' => $validated['id_pelanggan'],
                    'id_admin' => $adminId,
                    'tanggal_transaksi' => $validated['tanggal_transaksi'] ?? now(),
                    'total_bayar' => $totalBayar,
                    'status_transaksi' => $this->formatStatusForDb($status),
                ]);

                foreach ($rowsDetail as $row) {
                    DetailTransaksi::create([
                        'id_transaksi' => $transaksi->id_transaksi,
                        'id_detail' => $row['id_detail'],
                        'jumlah_beli' => $row['jumlah_beli'],
                        'subtotal' => $row['subtotal'],
                    ]);
                }

                return $transaksi->load(['pelanggan', 'admin', 'detailTransaksi.detailProduk.produk']);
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
            'message' => 'Transaksi berhasil dibuat.',
            'data' => $transaksi,
        ], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $request->merge([
            'status_transaksi' => $request->filled('status_transaksi')
                ? strtolower((string) $request->input('status_transaksi'))
                : null,
        ]);

        $validated = $request->validate([
            'status_transaksi' => ['required', Rule::in(['pending', 'proses', 'selesai', 'batal'])],
            'id_admin' => ['nullable', 'integer', 'exists:tb_admin,id_admin'],
        ]);

        try {
            $transaksi = DB::transaction(function () use ($validated, $id, $request) {
                $transaksi = Transaksi::with('detailTransaksi')
                    ->where('id_transaksi', $id)
                    ->lockForUpdate()
                    ->first();

                if (! $transaksi) {
                    return null;
                }

                $statusLama = strtolower(trim((string) $transaksi->status_transaksi));
                $statusBaru = $validated['status_transaksi'];

                $wasReserved = $this->isStockReserved($statusLama);
                $willReserve = $this->isStockReserved($statusBaru);

                if (! $wasReserved && $willReserve) {
                    foreach ($transaksi->detailTransaksi as $item) {
                        $detailProduk = DetailProduk::where('id_detail', $item->id_detail)
                            ->lockForUpdate()
                            ->firstOrFail();

                        if ($detailProduk->stok < $item->jumlah_beli) {
                            throw ValidationException::withMessages([
                                'status_transaksi' => ["Stok detail produk ID {$item->id_detail} tidak mencukupi (sisa {$detailProduk->stok})."],
                            ]);
                        }

                        $detailProduk->decrement('stok', $item->jumlah_beli);
                    }
                } elseif ($wasReserved && ! $willReserve) {
                    foreach ($transaksi->detailTransaksi as $item) {
                        $detailProduk = DetailProduk::where('id_detail', $item->id_detail)
                            ->lockForUpdate()
                            ->firstOrFail();

                        $detailProduk->increment('stok', $item->jumlah_beli);
                    }
                }

                $updatePayload = [
                    'status_transaksi' => $this->formatStatusForDb($statusBaru),
                ];

                if (array_key_exists('id_admin', $validated) && $validated['id_admin'] !== null) {
                    $updatePayload['id_admin'] = $validated['id_admin'];
                } elseif ($request->user()?->id_admin && ! $transaksi->id_admin) {
                    $updatePayload['id_admin'] = $request->user()->id_admin;
                }

                $transaksi->update($updatePayload);

                return $transaksi->fresh(['pelanggan', 'admin', 'detailTransaksi.detailProduk.produk']);
            });
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak dapat mengubah status transaksi.',
                'errors' => $e->errors(),
            ], 422);
        }

        if (! $transaksi) {
            return response()->json([
                'success' => false,
                'message' => 'Transaksi tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Status transaksi berhasil diperbarui.',
            'data' => $transaksi,
        ], 200);
    }

    public function destroy(string $id): JsonResponse
    {
        $deleted = DB::transaction(function () use ($id) {
            $transaksi = Transaksi::with('detailTransaksi')
                ->where('id_transaksi', $id)
                ->lockForUpdate()
                ->first();

            if (! $transaksi) {
                return false;
            }

            if ($this->isStockReserved($transaksi->status_transaksi)) {
                foreach ($transaksi->detailTransaksi as $item) {
                    $detailProduk = DetailProduk::where('id_detail', $item->id_detail)
                        ->lockForUpdate()
                        ->first();

                    if ($detailProduk) {
                        $detailProduk->increment('stok', $item->jumlah_beli);
                    }
                }
            }

            DetailTransaksi::where('id_transaksi', $transaksi->id_transaksi)->delete();
            $transaksi->delete();

            return true;
        });

        if (! $deleted) {
            return response()->json([
                'success' => false,
                'message' => 'Transaksi tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Transaksi berhasil dihapus.',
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

    private function formatStatusForDb(string $status): string
    {
        return ucfirst(strtolower($status));
    }
}
