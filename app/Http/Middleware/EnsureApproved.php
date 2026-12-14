<?php

namespace App\Http\Middleware;

use App\Support\TutorStage;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Classes, students ... only for approved tutors with a profile.
 *
 *   API: 403 {"message": "...", "stage": "profile|pending|..."}
 *   Web: to the right page (register / profile / waiting)
 */
class EnsureApproved
{
    public function handle(Request $request, Closure $next): Response
    {
        $stage = TutorStage::of($request->user());

        if ($stage === TutorStage::READY) {
            return $next($request);
        }

        // A super admin who is not a tutor goes to the admin panel
        if ($request->user()->isSuperAdmin() && ! $request->is('api/*')) {
            return redirect()->route('admin.index');
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['message' => TutorStage::message($stage), 'stage' => $stage], 403);
        }

        return redirect()->route(match ($stage) {
            TutorStage::REGISTER => 'register',
            TutorStage::PROFILE => 'profile.edit',
            default => 'waiting',
        });
    }
}
