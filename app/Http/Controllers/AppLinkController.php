<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * The phone app opens web reports inside the app:
 *   POST /api/v1/web-link {to: "/reports/income?month=2026-12"}
 *     -> {path}: a link that works once, for 2 minutes
 *   GET  /app/open?...  logs in the web page (no sidebar: "in app") and opens it
 */
class AppLinkController extends Controller
{
    /** Pages the app may open */
    public const ALLOWED = ['/reports', '/unpaid-admissions', '/cards/report'];

    /** A report page of this site (no other host) */
    public static function allowed(string $to): bool
    {
        $path = parse_url($to, PHP_URL_PATH) ?: '';

        return ! str_contains($to, '//')
            && collect(self::ALLOWED)->contains(fn ($p) => $path === $p || str_starts_with($path, $p.'/'));
    }

    public function create(Request $request): JsonResponse
    {
        $data = $request->validate(['to' => ['required', 'string', 'max:500']]);
        $to = '/'.ltrim($data['to'], '/');
        abort_unless(self::allowed($to), 422, 'This page cannot be opened from the app.');

        $nonce = Str::random(32);
        Cache::put('app-link:'.$nonce, $request->user()->id, now()->addMinutes(2));

        // A path (the app adds the server address it already uses)
        return response()->json([
            'path' => URL::temporarySignedRoute('app.open', now()->addMinutes(2), ['n' => $nonce, 'to' => $to], absolute: false),
        ]);
    }

    public function open(Request $request): RedirectResponse
    {
        // Once only: the nonce is taken out of the cache
        $userId = Cache::pull('app-link:'.$request->query('n'));
        abort_unless($userId, 403, 'This link was used or has expired. Open it again from the app.');

        Auth::guard('web')->login(User::query()->findOrFail($userId));
        $request->session()->regenerate();
        $request->session()->put('in_app', true);

        return redirect((string) $request->query('to', '/reports'));
    }
}
