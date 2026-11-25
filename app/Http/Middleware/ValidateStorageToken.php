<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ValidateStorageToken
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response {
        $token = $request->bearerToken();
        $apiKey = config('storage.api_key');

        if (
            !is_string($apiKey) ||
            empty($apiKey) ||
            empty($token) ||
            !hash_equals($apiKey, $token)
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Acceso no autorizado.',
            ], 401);
        }

        return $next($request);
    }
}
