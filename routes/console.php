<?php

use App\Models\User;
use App\Support\Phone;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Clean up old login codes every day
Schedule::command('model:prune', ['--model' => [App\Models\OtpCode::class]])->daily();

// Make a NexoraIT staff member a super admin (they log in once first):
//   php artisan nexora:super-admin 0771234567
Artisan::command('nexora:super-admin {mobile} {--remove}', function (string $mobile) {
    $user = User::query()->where('mobile', Phone::normalize($mobile))->first();

    if (! $user) {
        $this->error('No user with this number. Log in once with it, then run this again.');

        return 1;
    }

    $user->forceFill(['is_super_admin' => ! $this->option('remove')])->save();
    $this->info($user->mobile.($this->option('remove') ? ' is no longer a super admin.' : ' is now a super admin. Open /admin'));

    return 0;
})->purpose('Make a user a Nexora super admin');
