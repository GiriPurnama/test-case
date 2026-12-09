<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordIsChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->must_change_password && ! $request->routeIs('profile.*')) {
            return redirect()->route('profile.edit')
                ->with('status', 'Demi keamanan, ganti password Anda terlebih dahulu sebelum melanjutkan.');
        }

        return $next($request);
    }
}
