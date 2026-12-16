<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Role Business Owner (stakeholder) hanya boleh membaca dan memberi keputusan sign-off.
 */
class EnsureNotStakeholder
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->isStakeholder() && ! $request->isMethod('GET')) {
            $allowed = $request->routeIs('logout', 'profile.*', 'notifications.*', 'cycles.signoff', 'password.*');

            if (! $allowed) {
                abort(403, 'Role Business Owner hanya dapat melihat data dan memberi keputusan sign-off.');
            }
        }

        return $next($request);
    }
}
