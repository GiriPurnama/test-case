<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureValidApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('uat.api_token');

        if ($expected === '') {
            return response()->json(['message' => 'API dinonaktifkan.'], 404);
        }

        $token = (string) ($request->header('X-Api-Token') ?: $request->query('token'));

        if (! hash_equals($expected, $token)) {
            return response()->json(['message' => 'Token API tidak valid.'], 401);
        }

        return $next($request);
    }
}
