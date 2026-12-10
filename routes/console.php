<?php

use Illuminate\Support\Facades\Schedule;

// Clean up old login codes every day
Schedule::command('model:prune', ['--model' => [App\Models\OtpCode::class]])->daily();
