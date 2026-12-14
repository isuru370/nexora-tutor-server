<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Services\Auth\EmailVerificationService;
use App\Services\Auth\OtpException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 2nd login step for super admins: a code sent to the admin's email.
 *
 *   GET  /admin/verify          sends the code (first visit) and asks for it
 *   POST /admin/verify/send     send again
 *   POST /admin/verify          check it -> admin panel
 */
class AdminLoginController extends Controller
{
    public function __construct(protected EmailVerificationService $codes)
    {
    }

    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user?->isSuperAdmin(), 403);

        if ($request->session()->get(EnsureSuperAdmin::SESSION_KEY) === $user->id) {
            return redirect()->route('admin.index');
        }

        $error = null;
        if (! $request->session()->has('admin_code_sent')) {
            try {
                $this->codes->sendAdminCode($user);
                $request->session()->put('admin_code_sent', true);
            } catch (OtpException $e) {
                $error = $e->getMessage();
            }
        }

        return view('admin.verify', [
            'email' => $this->mask((string) EmailVerificationService::adminEmail($user)),
            'sendError' => $error,
        ]);
    }

    public function send(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);

        try {
            $this->codes->sendAdminCode($request->user());
        } catch (OtpException $e) {
            return back()->withErrors(['code' => $e->getMessage()]);
        }

        return back()->with('status', 'We sent a new code.');
    }

    public function verify(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user?->isSuperAdmin(), 403);

        $request->validate(['code' => ['required', 'regex:/^\d{6}$/']], ['code.regex' => 'Enter the 6-digit code from the email.']);

        try {
            $this->codes->verifyAdminCode($user, $request->input('code'));
        } catch (OtpException $e) {
            return back()->withErrors(['code' => $e->getMessage()]);
        }

        $request->session()->regenerate();
        $request->session()->forget('admin_code_sent');
        $request->session()->put(EnsureSuperAdmin::SESSION_KEY, $user->id);

        return redirect()->intended(route('admin.index'));
    }

    /** saman@example.com -> sa***@example.com */
    private function mask(string $email): string
    {
        if (! str_contains($email, '@')) {
            return $email;
        }

        [$name, $domain] = explode('@', $email, 2);

        return mb_substr($name, 0, 2).str_repeat('*', max(3, mb_strlen($name) - 2)).'@'.$domain;
    }
}
