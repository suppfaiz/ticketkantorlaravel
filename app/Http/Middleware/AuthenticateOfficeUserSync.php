<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateOfficeUserSync
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) config('services.sso.user_sync_token');

        if ($token === '') {
            return response()->json(['message' => 'Sinkronisasi pengguna kantor belum diaktifkan.'], 503);
        }

        if (app()->isProduction() && ! $request->isSecure()) {
            return response()->json(['message' => 'Gunakan HTTPS untuk sinkronisasi pengguna.'], 403);
        }

        if (! hash_equals($token, (string) $request->bearerToken())) {
            return response()->json(['message' => 'Token sinkronisasi tidak valid.'], 401, [
                'WWW-Authenticate' => 'Bearer',
            ]);
        }

        if (! $request->isJson()) {
            return response()->json(['message' => 'Gunakan Content-Type application/json.'], 415);
        }

        return $next($request);
    }
}
