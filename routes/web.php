<?php

use App\Http\Controllers\Web\ClassController;
use App\Http\Controllers\Web\LoginController;
use App\Http\Controllers\Web\OnboardingController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Teacher web panel (Blade + Tailwind CSS)
|--------------------------------------------------------------------------
*/

Route::get('/', fn () => redirect()->route(auth()->check() ? 'classes.index' : 'login'));

Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'show'])->name('login');
    Route::post('login', [LoginController::class, 'sendCode'])->middleware('throttle:10,1');
    Route::get('login/verify', [LoginController::class, 'showVerify'])->name('login.verify');
    Route::post('login/verify', [LoginController::class, 'verify'])->middleware('throttle:10,1');
});

Route::middleware(['auth', 'tenant'])->group(function () {
    Route::post('logout', [LoginController::class, 'logout'])->name('logout');

    Route::get('onboarding', [OnboardingController::class, 'show'])->name('onboarding');
    Route::put('onboarding', [OnboardingController::class, 'update']);

    Route::middleware('onboarded')->group(function () {
        Route::get('classes', [ClassController::class, 'index'])->name('classes.index');
        Route::get('classes/create', [ClassController::class, 'create'])->name('classes.create');
        Route::post('classes', [ClassController::class, 'store'])->name('classes.store');
        Route::get('classes/{class}', [ClassController::class, 'show'])->whereNumber('class')->name('classes.show');
        Route::delete('classes/{class}', [ClassController::class, 'destroy'])->whereNumber('class')->name('classes.destroy');
    });
});
