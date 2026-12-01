<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * RBAC sederhana. Contoh pemakaian di route:
 *   ->middleware(EnsureRole::class.':mentor')
 *   ->middleware(EnsureRole::class.':admin_keuangan,super_admin')
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! in_array($user->role, $roles, true)) {
            return response()->json([
                'message' => 'Kamu tidak punya akses ke fitur ini.',
            ], 403);
        }

        return $next($request);
    }
}
