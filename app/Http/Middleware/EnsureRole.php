<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! $user->is_active) {
            abort(403, 'Akses ditolak: pengguna tidak aktif atau belum login.');
        }

        // Akun DEVELOPER memiliki hak Audit Total di seluruh rute
        if ($user->role === UserRole::DEVELOPER) {
            return $next($request);
        }

        $allowed = array_map(fn (string $role) => strtoupper(trim($role)), $roles);

        if (! in_array($user->role->value, $allowed, true)) {
            abort(403, 'Akses ditolak: hak akses Anda ('.$user->role->label().') tidak mencukupi untuk halaman ini.');
        }

        return $next($request);
    }
}
