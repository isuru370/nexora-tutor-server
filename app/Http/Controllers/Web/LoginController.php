<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Auth\LoginService;
use App\Services\Auth\OtpException;
use App\Services\Auth\OtpService;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Web login, same as the app: mobile number -> SMS code.
 *
 *   GET  /login           number form
 *   POST /login           send the code
 *   GET  /login/verify    code form
 *   POST /login/verify    log in
 *   POST /logout
 */
class LoginController extends Controller
{
    private const SESSION_MOBILE = 'login_mobile';

    public function __construct(
        protected OtpService $otp,
        protected LoginService $login,
    ) {
    }

    public function show(): View
    {
        return view('auth.login');
    }

    public function sendCode(Request $request): RedirectResponse
    {
        $request->validate(['mobile' => ['required', 'string', 'max:20']]);

        $mobile = Phone::normalize($request->input('mobile'));

        if (! $mobile) {
            return back()->withInput()->withErrors(['mobile' => 'Enter a valid mobile number, like 0771234567.']);
        }

        try {
            $this->otp->send($mobile, $request->ip());
        } catch (OtpException $e) {
            return back()->withInput()->withErrors(['mobile' => $e->getMessage()]);
        }

        $request->session()->put(self::SESSION_MOBILE, $mobile);

        return redirect()->route('login.verify');
    }

    public function showVerify(Request $request): View|RedirectResponse
    {
        $mobile = $request->session()->get(self::SESSION_MOBILE);

        if (! $mobile) {
            return redirect()->route('login');
        }

        return view('auth.verify', ['mobile' => Phone::display($mobile)]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'regex:/^\d{6}$/']], [
            'code.regex' => 'Enter the 6-digit code from the SMS.',
        ]);

        $mobile = $request->session()->get(self::SESSION_MOBILE);

        if (! $mobile) {
            return redirect()->route('login');
        }

        try {
            $this->otp->verify($mobile, $request->input('code'));
            [$user] = $this->login->loginOrRegister($mobile);
        } catch (OtpException $e) {
            return back()->withErrors(['code' => $e->getMessage()]);
        }

        Auth::guard('web')->login($user, remember: true);
        $request->session()->forget(self::SESSION_MOBILE);
        $request->session()->regenerate();

        // Nexora super admin: email code, then the admin panel
        if ($user->isSuperAdmin()) {
            return redirect()->route('admin.verify');
        }

        return redirect()->intended(route('classes.index'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
