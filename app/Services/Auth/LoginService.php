<?php

namespace App\Services\Auth;

use App\Models\CategoryType;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * After a correct SMS code (API and web): find the user, or make a new
 * teacher account for a number that has never logged in.
 */
class LoginService
{
    /**
     * @return array{0: User, 1: bool}  [user with tenant loaded, is new]
     *
     * @throws OtpException  the account is disabled
     */
    public function loginOrRegister(string $mobile): array
    {
        [$user, $isNew] = DB::transaction(function () use ($mobile) {
            $user = User::query()->where('mobile', $mobile)->lockForUpdate()->first();

            if ($user) {
                return [$user, false];
            }

            $tenant = Tenant::create([
                'plan' => 'trial',
                'trial_ends_at' => now()->addDays(Tenant::TRIAL_DAYS),
            ]);

            // Starting category names (Theory, Revision, Paper class)
            // (tenant_id is not mass assignable, so it is set directly)
            foreach (CategoryType::DEFAULTS as $i => $name) {
                $type = new CategoryType(['name' => $name, 'sort_order' => $i]);
                $type->tenant_id = $tenant->id;
                $type->save();
            }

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
            throw new OtpException('This account is disabled. Please contact Nexora.', 403);
        }

        $user->forceFill([
            'mobile_verified_at' => $user->mobile_verified_at ?? now(),
            'last_login_at' => now(),
        ])->save();

        return [$user, $isNew];
    }

    /** Teacher name / business name still missing */
    public static function needsOnboarding(User $user): bool
    {
        return ! filled($user->name) || ! $user->tenant->isOnboarded();
    }
}
