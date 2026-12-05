<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        $status = (string) $user->account_status;

        if (in_array($status, ['blocked', 'deleted', 'pending'], true)) {
            $user->currentAccessToken()?->delete();

            return response()->json([
                'message' => 'Akun tidak aktif atau diblokir.',
                'code' => 'akun_tidak_aktif',
            ], 403);
        }

        if ($status === 'suspended') {
            $isReadMethod = in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true);
            $isLogout = $request->is('api/logout');

            if (! $isReadMethod && ! $isLogout) {
                return response()->json([
                    'message' => 'Akun sedang ditangguhkan (hanya mode baca). Transaksi dan perubahan data dinonaktifkan sementara.',
                    'code' => 'akun_ditangguhkan',
                ], 403);
            }
        }

        return $next($request);
    }
}
