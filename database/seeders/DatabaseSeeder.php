<?php

namespace Database\Seeders;

use App\Models\Tenant;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Database\Seeder;

/**
 * Fresh start: only the Nexora super admin.
 *
 *   php artisan migrate:fresh --seed
 *
 * Numbers come from NEXORA_SUPER_ADMINS, the email from NEXORA_ADMIN_EMAIL.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::query()->firstOrCreate(['name' => 'NexoraIT']);
        $tenant->forceFill([
            'status' => 'approved',
            'approved_at' => now(),
            'profile_completed_at' => now(),
        ])->save();

        foreach ((array) config('services.nexora.super_admins') as $number) {
            $mobile = Phone::normalize($number);
            if (! $mobile) {
                $this->command?->warn("Skipped bad number: {$number}");

                continue;
            }

            $user = User::query()->firstOrNew(['mobile' => $mobile]);
            $user->fill([
                'tenant_id' => $user->tenant_id ?? $tenant->id,
                'name' => $user->name ?? 'Nexora Admin',
                'email' => $user->email ?? config('services.nexora.admin_email'),
                'role' => User::ROLE_OWNER,
            ]);
            $user->forceFill(['is_super_admin' => true, 'email_verified_at' => now()])->save();

            $this->command?->info("Super admin: {$mobile} (email code to ".($user->email ?: 'NEXORA_ADMIN_EMAIL — not set!').')');
        }
    }
}
