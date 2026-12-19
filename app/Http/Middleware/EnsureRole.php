<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use App\Models\Pelanggan;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        if (! $user || ! $token) {
            return response()->json([
                'success' => false,
                'message' => 'Token tidak valid atau sudah kedaluwarsa.',
            ], 401);
        }

        $modelValid = match ($role) {
            'admin' => $user instanceof Admin,
            'pelanggan' => $user instanceof Pelanggan,
            default => false,
        };

        $abilities = is_array($token->abilities ?? null) ? $token->abilities : [];
        $hasRole = in_array('*', $abilities, true) || in_array("role:{$role}", $abilities, true);

        if (! $modelValid || ! $hasRole) {
            return response()->json([
                'success' => false,
                'message' => "Akses ditolak. Endpoint ini khusus untuk {$role}.",
            ], 403);
        }

        return $next($request);
    }
}
