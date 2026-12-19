<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AdminAuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $admin = Admin::where('username', $credentials['username'])->first();

        if (! $admin || ! Hash::check($credentials['password'], $admin->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Username atau password salah.',
            ], 401);
        }

        // Hapus token lama jika ingin satu sesi aktif per admin, atau biarkan untuk multi-device
        $admin->tokens()->delete();

        $token = $admin->createToken('admin-token', ['role:admin'])->plainTextToken;

        // Simpan admin yang baru login sebagai admin aktif terakhir
        cache()->put('last_active_admin_id', $admin->id_admin, now()->addHours(12));

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil.',
            'data' => [
                'token' => $token,
                'token_type' => 'Bearer',
                'admin' => [
                    'id_admin'   => $admin->id_admin,
                    'id_nama'    => $admin->id_nama,
                    'username'   => $admin->username,
                    'email'      => $admin->email,
                    'no_telepon' => $admin->no_telepon,
                ],
            ],
        ], 200);
    }

    public function me(Request $request): JsonResponse
    {
        $admin = $request->user();

        return response()->json([
            'success' => true,
            'data' => [
                'id_admin'   => $admin->id_admin,
                'id_nama'    => $admin->id_nama,
                'username'   => $admin->username,
                'email'      => $admin->email,
                'no_telepon' => $admin->no_telepon,
            ],
        ], 200);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil.',
        ], 200);
    }
}
