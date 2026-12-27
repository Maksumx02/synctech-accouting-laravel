<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifySyncSecret
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('synchtech.sync_shared_secret', '');
        $provided = (string) $request->header('X-Sync-Secret', '');

        if ($expected === '' || $provided === '' || ! hash_equals($expected, $provided)) {
            return response()->json([
                'message' => 'Unauthorized: X-Sync-Secret tidak valid.',
            ], 401);
        }

        return $next($request);
    }
}
