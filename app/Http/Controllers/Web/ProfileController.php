<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProfileRequest;
use App\Models\Image;
use App\Models\TutorNotice;
use App\Services\Auth\EmailVerificationService;
use App\Services\Auth\OtpException;
use App\Services\Profile\ProfileService;
use App\Support\PlatformSettings;
use App\Support\TutorStage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Web sign-up and profile (same ProfileService as the app).
 *
 *   /register   name (first login)
 *   /profile    profile form, photo, logo, email code, SMS sender name
 *   /waiting    "Nexora will approve your account"
 */
class ProfileController extends Controller
{
    public function __construct(protected ProfileService $profiles)
    {
    }

    public function showRegister(Request $request): View|RedirectResponse
    {
        if (TutorStage::of($request->user()) !== TutorStage::REGISTER) {
            return redirect()->route('profile.edit');
        }

        return view('profile.register');
    }

    public function register(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:150']], [], ['name' => 'full name']);
        $this->profiles->register($request->user(), $data['name']);

        return redirect()->route('profile.edit');
    }

    public function edit(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if (TutorStage::of($user) === TutorStage::REGISTER) {
            return redirect()->route('register');
        }

        return view('profile.edit', [
            'user' => $user,
            'tenant' => $user->tenant,
            'stage' => TutorStage::of($user),
            'photo' => Image::for(Image::USER_PHOTO, $user->id),
            'logo' => Image::for(Image::LOGO, $user->tenant_id),
            'pricing' => PlatformSettings::smsPricing(),
        ]);
    }

    public function update(ProfileRequest $request): RedirectResponse
    {
        $request->validate([
            'photo' => ['nullable', 'image', 'max:5120'],
            'logo' => ['nullable', 'image', 'max:5120'],
        ]);

        $user = $request->user();
        $firstTime = TutorStage::of($user) === TutorStage::PROFILE;

        $this->profiles->update($user, $request->validated());

        if ($file = $request->file('photo')) {
            $this->profiles->savePhoto($user, $file);
        }
        if ($file = $request->file('logo')) {
            $this->profiles->saveLogo($user->tenant, $file);
        }
        if ($request->boolean('remove_photo')) {
            $this->profiles->removeImage(Image::USER_PHOTO, $user->id);
        }
        if ($request->boolean('remove_logo')) {
            $this->profiles->removeImage(Image::LOGO, $user->tenant_id);
        }

        return $firstTime
            ? redirect()->route('waiting')
            : back()->with('status', 'Profile saved.');
    }

    public function sendEmailCode(Request $request, EmailVerificationService $emails): RedirectResponse
    {
        try {
            $emails->send($request->user());
        } catch (OtpException $e) {
            return back()->withErrors(['email_code' => $e->getMessage()]);
        }

        return back()->with('email_code_sent', true)->with('status', 'We sent a code to '.$request->user()->email.'.');
    }

    public function verifyEmail(Request $request, EmailVerificationService $emails): RedirectResponse
    {
        $request->validate(['code' => ['required', 'regex:/^\d{6}$/']], ['code.regex' => 'Enter the 6-digit code from the email.']);

        try {
            $emails->verify($request->user(), $request->input('code'));
        } catch (OtpException $e) {
            return back()->with('email_code_sent', true)->withErrors(['email_code' => $e->getMessage()]);
        }

        return back()->with('status', 'Email verified.');
    }

    public function requestSender(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $request->validate(['sender_name' => ['required', 'string', 'max:11']]);
        $this->profiles->requestSender($request->user()->tenant, $request->input('sender_name'));

        return back()->with('status', 'Sender name sent to Nexora. We will contact you about the payment.');
    }

    public function waiting(Request $request): View|RedirectResponse
    {
        $stage = TutorStage::of($request->user());

        return match ($stage) {
            TutorStage::READY => redirect()->route('classes.index'),
            TutorStage::REGISTER => redirect()->route('register'),
            TutorStage::PROFILE => redirect()->route('profile.edit'),
            default => view('profile.waiting', ['stage' => $stage, 'tenant' => $request->user()->tenant]),
        };
    }

    /** Close a message from Nexora */
    public function readNotice(Request $request, int $notice): RedirectResponse
    {
        TutorNotice::query()
            ->where('tenant_id', $request->user()->tenant_id)
            ->whereKey($notice)
            ->update(['read_at' => now()]);

        return back();
    }

    public function photo(Request $request): Response
    {
        return $this->image(Image::USER_PHOTO, $request->user()->id);
    }

    public function logo(Request $request): Response
    {
        return $this->image(Image::LOGO, $request->user()->tenant_id);
    }

    private function image(string $kind, int $ownerId): Response
    {
        $image = Image::query()->where('kind', $kind)->where('owner_id', $ownerId)->firstOrFail()->makeVisible('data');

        return response($image->bytes(), 200, ['Content-Type' => $image->mime, 'Cache-Control' => 'private, max-age=31536000']);
    }
}
