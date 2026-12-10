<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Auth\OtpService;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mobile number + SMS code login. No passwords.
 *
 *   POST /api/v1/auth/otp/request   {mobile}
 *   POST /api/v1/auth/otp/verify    {mobile, code, device_name?}  -> token
 *   GET  /api/v1/me
 *   PUT  /api/v1/me                 {name, business_name, subject?}  (onboarding)
 *   POST /api/v1/auth/logout
 *
 * A number that has never logged in gets a new teacher account (tenant)
 * on its first successful verify; the app then shows the onboarding screen.
 */
class AuthController extends Controller
{
    public function __construct(protected OtpService $otp)
    {
    }

    public function requestOtp(Request $request): JsonResponse
    {
        $request->validate(['mobile' => ['required', 'string', 'max:20']]);
        $mobile = $this->mobile($request);

        $result = $this->otp->send($mobile, $request->ip());

        return response()->json([
            'message' => 'We sent a code to '.Phone::display($mobile).'.',
            'mobile' => $mobile,
            'expires_in' => $result['expires_in'],
        ]);
    }

    public function verifyOtp(Request $request): JsonResponse
    {
        $request->validate([
            'mobile' => ['required', 'string', 'max:20'],
            'code' => ['required', 'string', 'regex:/^\d{4,8}$/'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $mobile = $this->mobile($request);

        $this->otp->verify($mobile, $request->string('code')->toString());

        [$user, $isNew] = DB::transaction(function () use ($mobile) {
            $user = User::query()->where('mobile', $mobile)->lockForUpdate()->first();

            if ($user) {
                return [$user, false];
            }

            $tenant = Tenant::create([
                'plan' => 'trial',
                'trial_ends_at' => now()->addDays(Tenant::TRIAL_DAYS),
            ]);

            $user = User::create([
                'tenant_id' => $tenant->id,
                'mobile' => $mobile,
                'role' => User::ROLE_OWNER,
            ]);

            return [$user, true];
        });

        // Fresh copy: a new row has no DB defaults (is_active ...) in memory
        $user = $user->fresh('tenant');

        if (! $user->is_active || ! $user->tenant?->is_active) {
            return response()->json(['message' => 'This account is disabled. Please contact Nexora.'], 403);
        }

        $user->forceFill([
            'mobile_verified_at' => $user->mobile_verified_at ?? now(),
            'last_login_at' => now(),
        ])->save();

        $token = $user->createToken($request->input('device_name') ?: 'mobile')->plainTextToken;

        return response()->json([
            'token' => $token,
            'is_new' => $isNew,
        ] + $this->profile($user));
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json($this->profile($request->user()->load('tenant')));
    }

    /** Onboarding / edit profile */
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'business_name' => [$user->isOwner() ? 'required' : 'prohibited', 'string', 'max:150'],
            'subject' => ['nullable', 'string', 'max:100'],
        ]);

        DB::transaction(function () use ($user, $data) {
            $user->update(['name' => $data['name']]);

            if ($user->isOwner()) {
                $user->tenant->update([
                    'name' => $data['business_name'],
                    'subject' => $data['subject'] ?? $user->tenant->subject,
                ]);
            }
        });

        return response()->json($this->profile($user->fresh('tenant')));
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    /* ------------------------------------------------------------------ */

    protected function mobile(Request $request): string
    {
        $mobile = Phone::normalize($request->input('mobile'));

        if (! $mobile) {
            throw ValidationException::withMessages([
                'mobile' => 'Enter a valid mobile number, like 0771234567.',
            ]);
        }

        return $mobile;
    }

    protected function profile(User $user): array
    {
        $tenant = $user->tenant;

        return [
            'needs_onboarding' => ! filled($user->name) || ! $tenant->isOnboarded(),
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'mobile' => $user->mobile,
                'role' => $user->role,
            ],
            'tenant' => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'subject' => $tenant->subject,
                'plan' => $tenant->plan,
                'trial_ends_at' => $tenant->trial_ends_at?->toDateString(),
                'sms_balance' => $tenant->sms_balance,
            ],
        ];
    }
}
