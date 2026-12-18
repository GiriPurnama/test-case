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
 * Referer). Identitas aktor ditentukan server lewat UAT_API_USER_EMAIL;
 * header X-User-Email dari klien ditolak agar tidak bisa menyamar.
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

        if ($request->headers->has('X-User-Email')) {
            return response()->json([
                'message' => 'Header X-User-Email tidak didukung. Aktor API ditentukan oleh server.',
            ], 400);
        }

        $email = trim((string) config('uat.api_user_email'));

        if ($email !== '') {
            $user = User::query()->where('email', $email)->where('is_active', true)->first();

            if (! $user) {
                return response()->json(['message' => 'Akun API yang dikonfigurasi tidak ditemukan atau nonaktif.'], 403);
            }

            $request->attributes->set('api_user', $user);
        }

        return $next($request);
    }
}
