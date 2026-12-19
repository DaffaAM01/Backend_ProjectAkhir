<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\DetailProduk;
use App\Models\DetailTransaksi;
use App\Models\Transaksi;
use App\Services\WhatsAppService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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

    public function show(Request $request, string $id): JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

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
            'tanggal_transaksi' => ['nullable', 'date'],
            'status_transaksi' => ['required', Rule::in(['pending', 'proses', 'selesai', 'batal'])],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id_detail' => ['required', 'integer', 'exists:tb_detail_produk,id_detail'],
            'items.*.jumlah_beli' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $transaksi = $this->createTransaksiInternal([
                'id_pelanggan' => (int) $validated['id_pelanggan'],
                'id_admin' => $request->user()?->id_admin,
                'tanggal_transaksi' => $validated['tanggal_transaksi'] ?? now(),
                'status_transaksi' => $validated['status_transaksi'],
                'items' => $validated['items'],
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi stok gagal.',
                'errors' => $e->errors(),
            ], 422);
        }

        $this->kirimNotifikasiCheckout($transaksi, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Transaksi berhasil dibuat.',
            'data' => $transaksi,
        ], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $request->merge([
            'status_transaksi' => $request->filled('status_transaksi')
                ? strtolower((string) $request->input('status_transaksi'))
                : null,
        ]);

        $validated = $request->validate([
            'status_transaksi' => ['required', Rule::in(['pending', 'proses', 'selesai', 'batal'])],
        ]);

        $statusLama = null;

        try {
            $transaksi = DB::transaction(function () use ($validated, $id, $request, &$statusLama) {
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

                $adminId = $request->user()?->id_admin;
                if ($adminId && ! $transaksi->id_admin) {
                    $updatePayload['id_admin'] = $adminId;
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

        $statusBaru = strtolower(trim((string) $transaksi->status_transaksi));

        if ($statusLama !== $statusBaru) {
            $pelanggan = $transaksi->pelanggan;
            $noPelanggan = $pelanggan?->no_telepon
                ?? $pelanggan?->no_hp
                ?? $pelanggan?->nomor_wa
                ?? $pelanggan?->telepon
                ?? $pelanggan?->hp
                ?? null;
            $namaPelanggan = $pelanggan?->nama ?? $pelanggan?->nama_pelanggan ?? 'Pelanggan';
            $totalFormatted = 'Rp' . number_format((float) $transaksi->total_bayar, 0, ',', '.');

            if ($noPelanggan) {
                $pesan = match ($statusBaru) {
                    'pending' => "Halo {$namaPelanggan},\n"
                        . "Pesanan kamu #{$transaksi->id_transaksi} sudah diterima dan berstatus Pending (total {$totalFormatted}). Menunggu konfirmasi.",
                    'proses' => "Halo {$namaPelanggan},\n"
                        . "Pesanan kamu #{$transaksi->id_transaksi} sedang diproses, harap segera diambil.",
                    'selesai' => "Halo {$namaPelanggan},\n"
                        . "Terima kasih sudah berbelanja! Pesanan kamu #{$transaksi->id_transaksi} telah selesai.",
                    'batal' => "Halo {$namaPelanggan},\n"
                        . "Mohon maaf, pesanan kamu #{$transaksi->id_transaksi} telah dibatalkan.",
                    default => null,
                };

                if ($pesan) {
                    app(WhatsAppService::class)->send($noPelanggan, $pesan);
                }
            }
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

    public function checkout(Request $request): JsonResponse
    {
        $user = $request->user();
        $idPelanggan = $user?->id_pelanggan;

        if (! $idPelanggan) {
            return response()->json([
                'success' => false,
                'message' => 'Akun pelanggan tidak terdeteksi.',
            ], 403);
        }

        $validated = $request->validate([
            'tanggal_transaksi' => ['nullable', 'date'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id_detail' => ['required', 'integer', 'exists:tb_detail_produk,id_detail'],
            'items.*.jumlah_beli' => ['required', 'integer', 'min:1'],
        ]);

        $cachedAdminId = cache()->get('last_active_admin_id');
        $idAdmin = $cachedAdminId && Admin::whereKey($cachedAdminId)->exists()
            ? (int) $cachedAdminId
            : null;

        try {
            $transaksi = $this->createTransaksiInternal([
                'id_pelanggan' => (int) $idPelanggan,
                'id_admin' => $idAdmin,
                'tanggal_transaksi' => $validated['tanggal_transaksi'] ?? now(),
                'status_transaksi' => 'pending',
                'items' => $validated['items'],
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi stok gagal.',
                'errors' => $e->errors(),
            ], 422);
        }

        $this->kirimNotifikasiCheckout($transaksi, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Checkout berhasil. Pesanan sedang menunggu konfirmasi.',
            'data' => $transaksi,
        ], 201);
    }

    public function riwayat(Request $request): JsonResponse
    {
        $user = $request->user();
        $idPelanggan = $user?->id_pelanggan;

        if (! $idPelanggan) {
            return response()->json([
                'success' => false,
                'message' => 'Akses riwayat hanya untuk pelanggan.',
            ], 403);
        }

        $query = Transaksi::with(['detailTransaksi.detailProduk.produk'])
            ->where('id_pelanggan', $idPelanggan)
            ->orderByDesc('id_transaksi');

        if ($request->filled('status_transaksi')) {
            $status = ucfirst(strtolower(trim((string) $request->input('status_transaksi'))));
            $query->where('status_transaksi', $status);
        }

        $data = $query->get();

        return response()->json([
            'success' => true,
            'data' => $data,
        ], 200);
    }

    public function riwayatDetail(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $idPelanggan = $user?->id_pelanggan;

        if (! $idPelanggan) {
            return response()->json([
                'success' => false,
                'message' => 'Akses riwayat hanya untuk pelanggan.',
            ], 403);
        }

        $transaksi = Transaksi::with(['detailTransaksi.detailProduk.produk'])
            ->where('id_pelanggan', $idPelanggan)
            ->where('id_transaksi', $id)
            ->first();

        if (! $transaksi) {
            return response()->json([
                'success' => false,
                'message' => 'Riwayat transaksi tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $transaksi,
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

    private function createTransaksiInternal(array $payload): Transaksi
    {
        $status = strtolower((string) $payload['status_transaksi']);

        return DB::transaction(function () use ($payload, $status) {
            $totalBayar = 0;
            $rowsDetail = [];

            foreach ($payload['items'] as $item) {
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
                'id_pelanggan' => $payload['id_pelanggan'],
                'id_admin' => $payload['id_admin'],
                'tanggal_transaksi' => $payload['tanggal_transaksi'],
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
    }

    private function kirimNotifikasiCheckout(Transaksi $transaksi, mixed $requestUser = null): void
    {
        $wa = app(WhatsAppService::class);
        $kodeTransaksi = '#' . $transaksi->id_transaksi;
        $totalFormatted = 'Rp' . number_format((float) $transaksi->total_bayar, 0, ',', '.');

        $pelanggan = $transaksi->pelanggan;
        $namaPelanggan = $pelanggan?->nama
            ?? $pelanggan?->nama_pelanggan
            ?? $pelanggan?->username
            ?? 'Pelanggan';
        $noPelanggan = $pelanggan?->no_telepon
            ?? $pelanggan?->no_hp
            ?? $pelanggan?->nomor_wa
            ?? $pelanggan?->telepon
            ?? $pelanggan?->hp
            ?? null;

        if (! $noPelanggan) {
            Log::warning('Notif WA checkout dilewati: nomor pelanggan kosong.', [
                'id_transaksi' => $transaksi->id_transaksi,
                'id_pelanggan' => $transaksi->id_pelanggan,
            ]);
        }

        $admin = $transaksi->admin;
        if (! $admin && $requestUser && isset($requestUser->id_admin)) {
            $admin = $requestUser;
        }

        $noAdmin = $admin?->no_telepon
            ?? $admin?->no_hp
            ?? $admin?->nomor_wa
            ?? $admin?->telepon
            ?? null;

        $pesanAdmin = "Pesanan baru masuk ({$kodeTransaksi}).\n"
            . "Pelanggan: {$namaPelanggan}\n"
            . "Total: {$totalFormatted}\n"
            . "Status: {$transaksi->status_transaksi}";

        if ($noAdmin) {
            $wa->send($noAdmin, $pesanAdmin);
        } else {
            $wa->sendToAdmins($pesanAdmin);
        }

        if ($noPelanggan) {
            $wa->send(
                $noPelanggan,
                "Halo {$namaPelanggan},\n"
                    . "Pesanan kamu {$kodeTransaksi} sudah kami terima.\n"
                    . "Total: {$totalFormatted}\n"
                    . "Status: {$transaksi->status_transaksi}\n\n"
                    . "Terima kasih sudah berbelanja."
            );
        }
    }
    private function ensureAdmin(Request $request): ?JsonResponse
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        if (! $user instanceof Admin || ! $token) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Endpoint ini khusus untuk admin.',
            ], 403);
        }

        $abilities = is_array($token->abilities ?? null) ? $token->abilities : [];
        $hasAdminRole = in_array('*', $abilities, true) || in_array('role:admin', $abilities, true);

        if (! $hasAdminRole) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Role admin diperlukan.',
            ], 403);
        }

        return null;
    }
}
