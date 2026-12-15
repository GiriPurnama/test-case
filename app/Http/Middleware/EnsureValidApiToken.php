<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autentikasi API.
 *
 * Token WAJIB dikirim lewat header X-Api-Token (query string dinonaktifkan
 * secara default karena bocor ke access log, browser history, dan header
 * Referer). Header X-User-Email dapat dipakai untuk bertindak atas nama
 * pengguna tertentu sehingga akses mengikuti visibilitas proyeknya.
 */
class EnsureValidApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('uat.api_token');

        if ($expected === '') {
            return response()->json(['message' => 'API dinonaktifkan.'], 404);
        }

        $token = (string) $request->header('X-Api-Token');

        if ($token === '' && config('uat.api_allow_query_token', false)) {
            $token = (string) $request->query('token');
        }

        if (! hash_equals($expected, $token)) {
            return response()->json([
                'message' => 'Token API tidak valid.',
                'hint' => 'Kirim token pada header X-Api-Token.',
            ], 401);
        }

        $email = trim((string) $request->header('X-User-Email'));

        if ($email !== '') {
            $user = User::query()->where('email', $email)->where('is_active', true)->first();

            if (! $user) {
                return response()->json(['message' => 'Pengguna pada header X-User-Email tidak ditemukan atau nonaktif.'], 403);
            }

            $request->attributes->set('api_user', $user);
        }

        return $next($request);
    }
}
