<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    public function handle(
        Request $request,
        Closure $next,
        string ...$roles
    ): Response {

        // Pastikan user sudah login
        if (! $request->user()) {
            abort(401);
        }

        // Akun yang dinonaktifkan setelah login tidak boleh mempertahankan akses
        // sampai sesi berakhir. Role tetap selalu diambil dari user terautentikasi.
        if (! $request->user()->is_active || ! in_array($request->user()->role, $roles, true)) {
            abort(403);
        }

        return $next($request);
    }
}
