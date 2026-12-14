<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Batasi akses untuk role Developer.
 *
 * Developer hanya bekerja pada temuan yang ditugaskan kepadanya, sehingga
 * modul pengelolaan data pengujian (import test case, export, manual guide,
 * requirement, ronde UAT, dan administrasi proyek) tidak terbuka baginya.
 */
class EnsureUserIsNotDeveloper
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isDeveloper()) {
            abort(403, 'Halaman ini tidak dapat diakses oleh role Developer.');
        }

        return $next($request);
    }
}
