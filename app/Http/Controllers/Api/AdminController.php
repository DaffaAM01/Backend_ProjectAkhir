<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    public function index(): JsonResponse
    {
        $admins = Admin::orderByDesc('id_admin')->get();

        return response()->json([
            'success' => true,
            'data' => $admins,
        ], 200);
    }

    public function show(string $id): JsonResponse
    {
        $admin = Admin::find($id);

        if (! $admin) {
            return response()->json([
                'success' => false,
                'message' => 'Admin tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $admin,
        ], 200);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id_nama' => ['nullable', 'string', 'max:100'],
            'username' => ['required', 'string', 'max:50', Rule::unique('tb_admin', 'username')],
            'password' => ['required', 'string', 'min:6'],
            'email' => ['required', 'email', 'max:100', Rule::unique('tb_admin', 'email')],
            'no_telepon' => ['nullable', 'string', 'max:20'],
        ]);

        $admin = Admin::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Admin berhasil ditambahkan.',
            'data' => $admin,
        ], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $admin = Admin::find($id);

        if (! $admin) {
            return response()->json([
                'success' => false,
                'message' => 'Admin tidak ditemukan.',
            ], 404);
        }

        $validated = $request->validate([
            'id_nama' => ['sometimes', 'nullable', 'string', 'max:100'],
            'username' => [
                'sometimes',
                'required',
                'string',
                'max:50',
                Rule::unique('tb_admin', 'username')->ignore($admin->id_admin, 'id_admin'),
            ],
            'password' => ['sometimes', 'nullable', 'string', 'min:6'],
            'email' => [
                'sometimes',
                'required',
                'email',
                'max:100',
                Rule::unique('tb_admin', 'email')->ignore($admin->id_admin, 'id_admin'),
            ],
            'no_telepon' => ['sometimes', 'nullable', 'string', 'max:20'],
        ]);

        if (array_key_exists('password', $validated) && ($validated['password'] === null || $validated['password'] === '')) {
            unset($validated['password']);
        }

        $admin->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Admin berhasil diperbarui.',
            'data' => $admin->fresh(),
        ], 200);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $admin = Admin::find($id);

        if (! $admin) {
            return response()->json([
                'success' => false,
                'message' => 'Admin tidak ditemukan.',
            ], 404);
        }

        $currentAdmin = $request->user();
        if ($currentAdmin instanceof Admin && (int) $currentAdmin->id_admin === (int) $admin->id_admin) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak dapat menghapus akun admin yang sedang login.',
            ], 409);
        }

        if ($admin->transaksi()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Admin tidak dapat dihapus karena masih tercatat pada transaksi.',
            ], 409);
        }

        $admin->tokens()->delete();
        $admin->delete();

        return response()->json([
            'success' => true,
            'message' => 'Admin berhasil dihapus.',
        ], 200);
    }
}
