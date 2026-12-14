<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * /admin pages: NexoraIT super admins only, and only after the email code
 * of this login (2nd step, every login). Logging out clears it.
 */
class EnsureSuperAdmin
{
    public const SESSION_KEY = 'admin_verified_user';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user?->isSuperAdmin(), 403);

        if ($request->session()->get(self::SESSION_KEY) !== $user->id) {
            return redirect()->guest(route('admin.verify'));
        }

        return $next($request);
    }
}
