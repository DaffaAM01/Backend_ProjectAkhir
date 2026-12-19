<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Pelanggan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class PelangganAuthController extends Controller
{
    public function register(Request $request): JsonResponse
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

        $token = $pelanggan->createToken('pelanggan-token', ['role:pelanggan'])->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Registrasi pelanggan berhasil.',
            'token' => $token,
            'data' => $pelanggan,
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $pelanggan = Pelanggan::where('email', $validated['email'])->first();

        if (! $pelanggan || ! Hash::check($validated['password'], $pelanggan->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Email atau password salah.',
            ], 401);
        }

        $token = $pelanggan->createToken('pelanggan-token', ['role:pelanggan'])->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Login pelanggan berhasil.',
            'token' => $token,
            'data' => $pelanggan,
        ], 200);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $request->user(),
        ], 200);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logout pelanggan berhasil.',
        ], 200);
    }
}
