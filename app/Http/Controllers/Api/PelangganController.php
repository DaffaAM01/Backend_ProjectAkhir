<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Pelanggan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class PelangganController extends Controller
{
    public function index(): JsonResponse
    {
        $data = Pelanggan::orderByDesc('id_pelanggan')->get();

        return response()->json([
            'success' => true,
            'data' => $data,
        ], 200);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nama_pelanggan' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:100', 'unique:tb_pelanggan,email'],
            'password' => ['required', 'string', 'min:6'],
            'no_telepon' => ['required', 'string', 'max:20'],
        ]);

        $pelanggan = Pelanggan::create([
            'nama_pelanggan' => $validated['nama_pelanggan'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'no_telepon' => $validated['no_telepon'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Data pelanggan berhasil ditambahkan.',
            'data' => $pelanggan,
        ], 201);
    }

    public function show(string $id): JsonResponse
    {
        $pelanggan = Pelanggan::find($id);

        if (! $pelanggan) {
            return response()->json([
                'success' => false,
                'message' => 'Pelanggan tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $pelanggan,
        ], 200);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $pelanggan = Pelanggan::find($id);

        if (! $pelanggan) {
            return response()->json([
                'success' => false,
                'message' => 'Pelanggan tidak ditemukan.',
            ], 404);
        }

        $validated = $request->validate([
            'nama_pelanggan' => ['sometimes', 'required', 'string', 'max:100'],
            'email' => [
                'sometimes',
                'required',
                'email',
                'max:100',
                Rule::unique('tb_pelanggan', 'email')->ignore($pelanggan->id_pelanggan, 'id_pelanggan'),
            ],
            'password' => ['sometimes', 'nullable', 'string', 'min:6'],
            'no_telepon' => ['sometimes', 'required', 'string', 'max:20'],
        ]);

        if (array_key_exists('password', $validated)) {
            if (! empty($validated['password'])) {
                $validated['password'] = Hash::make($validated['password']);
            } else {
                unset($validated['password']);
            }
        }

        $pelanggan->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Data pelanggan berhasil diperbarui.',
            'data' => $pelanggan->fresh(),
        ], 200);
    }

    public function destroy(string $id): JsonResponse
    {
        $pelanggan = Pelanggan::find($id);

        if (! $pelanggan) {
            return response()->json([
                'success' => false,
                'message' => 'Pelanggan tidak ditemukan.',
            ], 404);
        }

        try {
            $pelanggan->delete();
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Pelanggan tidak dapat dihapus karena masih terkait dengan data lain.',
            ], 409);
        }

        return response()->json([
            'success' => true,
            'message' => 'Data pelanggan berhasil dihapus.',
        ], 200);
    }
}
