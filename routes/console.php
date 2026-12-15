<?php

use App\Models\User;
use App\Support\Phone;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Heartbeat: php artisan nexora_tutor:deploy checks that cron runs the schedule
Schedule::call(fn () => Illuminate\Support\Facades\Cache::put('nexora:scheduler', now()->timestamp, 3600))
    ->everyMinute()->name('nexora-heartbeat');

// Clean up old login codes every day
Schedule::command('model:prune', ['--model' => [App\Models\OtpCode::class]])->dailyAt('03:00')->timezone(config('services.nexora.timezone'));

// Class days close by themselves 2 hours after the class:
// attendance -> completed, none -> cancelled. (Hosting: cron "* * * * * php artisan schedule:run")
Artisan::command('sessions:close', function () {
    $done = app(App\Services\Schedule\CloseClassDays::class)->run();
    $this->info("Completed: {$done['completed']}, cancelled (no attendance): {$done['cancelled']}");
})->purpose('Close class days 2 hours after they end');
Schedule::command('sessions:close')->everyFifteenMinutes()->withoutOverlapping();

// Students who did not come for 60 days become inactive (not deleted)
Artisan::command('students:inactive', function () {
    $done = app(App\Services\Students\InactiveStudents::class)->run();
    $this->info('Made inactive: '.array_sum($done).' students ('.count($done).' tutors)');
})->purpose('Students with no attendance for 60 days become inactive');
Schedule::command('students:inactive')->dailyAt('02:30')->timezone(config('services.nexora.timezone'))->withoutOverlapping();

// Database backup to Google Drive every night (old ones removed after BACKUP_KEEP_DAYS)
Artisan::command('nexora:backup', function () {
    $log = app(App\Services\Backup\RunBackup::class)->run();
    if ($log->status !== 'success') {
        $this->error('Backup failed: '.$log->message);

        return 1;
    }
    $this->info("Backup uploaded to Google Drive: {$log->file_name} (".round($log->size / 1048576, 1).' MB)'
        .($log->removed ? ", removed {$log->removed} old" : ''));

    return 0;
})->purpose('Back up the database to Google Drive');
// Times are Sri Lanka time (the app itself keeps UTC)
Schedule::command('nexora:backup')->dailyAt('02:15')->timezone(config('services.nexora.timezone'))->withoutOverlapping(60)
    ->when(fn () => App\Services\Backup\GoogleDrive::configured());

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
