<?php

namespace App\Http\Middleware;

use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs after auth (API token or web session). Puts the user's tenant in
 * TenantContext and blocks disabled users / tenants.
 */
class ResolveTenant
{
    public function __construct(protected TenantContext $context)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $tenant = $user?->tenant;

        if (! $user || ! $user->is_active || ! $tenant || ! $tenant->is_active) {
            return $this->blocked($request);
        }

        $this->context->set($tenant);

        try {
            return $next($request);
        } finally {
            $this->context->forget();
        }
    }

    protected function blocked(Request $request): Response
    {
        $message = 'This account is disabled. Please contact Nexora.';

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => $message], 403);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();

        return redirect('/login')->withErrors(['mobile' => $message]);
    }
}
