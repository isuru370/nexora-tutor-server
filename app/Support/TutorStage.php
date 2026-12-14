<?php

namespace App\Support;

use App\Models\Tenant;
use App\Models\User;

/**
 * Where a logged-in tutor is in sign-up. The app and the web show the
 * screen for the stage; only "ready" can use classes, students ...
 *
 *   register   only the phone is known: ask the name
 *   profile    fill in the profile (first login after register)
 *   pending    profile done, waiting for Nexora to approve
 *   rejected   Nexora said no (status_note says why)
 *   suspended  stopped by Nexora
 *   ready      approved: the whole app
 */
class TutorStage
{
    public const REGISTER = 'register';
    public const PROFILE = 'profile';
    public const PENDING = 'pending';
    public const REJECTED = 'rejected';
    public const SUSPENDED = 'suspended';
    public const READY = 'ready';

    public static function of(User $user): string
    {
        $tenant = $user->tenant;

        if (! filled($user->name)) {
            return self::REGISTER;
        }

        if (! $tenant->profile_completed_at) {
            return self::PROFILE;
        }

        return match ($tenant->status) {
            Tenant::APPROVED => self::READY,
            Tenant::REJECTED => self::REJECTED,
            Tenant::SUSPENDED => self::SUSPENDED,
            default => self::PENDING,
        };
    }

    public static function message(string $stage): string
    {
        return match ($stage) {
            self::REGISTER => 'Please tell us your name first.',
            self::PROFILE => 'Please complete your profile first.',
            self::PENDING => 'Your account is waiting for Nexora to approve it.',
            self::REJECTED => 'Your account was not approved. Please contact Nexora.',
            self::SUSPENDED => 'Your account is suspended. Please contact Nexora.',
            default => '',
        };
    }
}
