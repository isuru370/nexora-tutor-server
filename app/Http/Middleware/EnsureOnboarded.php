<?php

namespace App\Http\Middleware;

use App\Services\Auth\LoginService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Web: send a teacher without a name / class name to the onboarding page first. */
class EnsureOnboarded
{
    public function handle(Request $request, Closure $next): Response
    {
        if (LoginService::needsOnboarding($request->user())) {
            return redirect()->route('onboarding');
        }

        return $next($request);
    }
}
