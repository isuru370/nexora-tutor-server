<?php

namespace App\Http\Middleware;

use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs after auth:sanctum. Puts the user's tenant in TenantContext and
 * blocks disabled users / tenants.
 */
class ResolveTenant
{
    public function __construct(protected TenantContext $context)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->is_active) {
            return response()->json(['message' => 'Your account is disabled.'], 403);
        }

        $tenant = $user->tenant;

        if (! $tenant || ! $tenant->is_active) {
            return response()->json(['message' => 'This account is disabled. Please contact Nexora.'], 403);
        }

        $this->context->set($tenant);

        try {
            return $next($request);
        } finally {
            $this->context->forget();
        }
    }
}
