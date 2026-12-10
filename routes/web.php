<?php

use App\Http\Controllers\Admin\TutorCardController;
use App\Http\Controllers\Web\ClassController;
use App\Http\Controllers\Web\LoginController;
use App\Http\Controllers\Web\OnboardingController;
use App\Http\Controllers\Web\StudentController;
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

        Route::get('students', [StudentController::class, 'index'])->name('students.index');
        Route::get('students/create', [StudentController::class, 'create'])->name('students.create');
        Route::post('students', [StudentController::class, 'store'])->name('students.store');
        Route::get('students/{student}', [StudentController::class, 'show'])->whereNumber('student')->name('students.show');
        Route::get('students/{student}/edit', [StudentController::class, 'edit'])->whereNumber('student')->name('students.edit');
        Route::put('students/{student}', [StudentController::class, 'update'])->whereNumber('student')->name('students.update');
        Route::get('students/{student}/photo', [StudentController::class, 'photo'])->whereNumber('student')->name('students.photo');
    });
});

/*
|--------------------------------------------------------------------------
| Super admin (NexoraIT): tutors' ID cards
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'super.admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [TutorCardController::class, 'index'])->name('index');
    Route::get('tutors/{tenant}', [TutorCardController::class, 'show'])->name('tutors.show');
    Route::put('tutors/{tenant}/prefix', [TutorCardController::class, 'prefix'])->name('tutors.prefix');
    Route::post('tutors/{tenant}/design', [TutorCardController::class, 'design'])->name('tutors.design');
    Route::post('tutors/{tenant}/cards', [TutorCardController::class, 'generate'])->name('tutors.cards');
    Route::get('tutors/{tenant}/cards/download', [TutorCardController::class, 'download'])->name('tutors.cards.download');
    Route::post('tutors/{tenant}/cards/printed', [TutorCardController::class, 'printed'])->name('tutors.cards.printed');
});
