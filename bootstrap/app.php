<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'tenant' => \App\Http\Middleware\ResolveTenant::class,
            'approved' => \App\Http\Middleware\EnsureApproved::class,
            'super.admin' => \App\Http\Middleware\EnsureSuperAdmin::class,
        ]);

        // Safe browser headers on every response
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        // Logged-in teacher opening /login goes to the classes page
        $middleware->redirectUsersTo('/classes');

        // The API answers 401 JSON, never a redirect to a login page.
        $middleware->redirectGuestsTo(
            fn (Request $request) => $request->is('api/*') ? null : '/login'
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson()
        );
    })
    ->create();
