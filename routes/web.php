<?php

use App\Http\Controllers\Admin\AdminLoginController;
use App\Http\Controllers\Admin\TutorCardController;
use App\Http\Controllers\Admin\TutorController;
use App\Http\Controllers\Web\ClassController;
use App\Http\Controllers\Web\LoginController;
use App\Http\Controllers\Web\ProfileController;
use App\Http\Controllers\Web\StudentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Teacher web panel (Blade + Tailwind CSS)
|--------------------------------------------------------------------------
*/

Route::get('/', fn () => redirect()->route(match (true) {
    ! auth()->check() => 'login',
    auth()->user()->isSuperAdmin() => 'admin.index',
    default => 'classes.index',
}));

Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'show'])->name('login');
    Route::post('login', [LoginController::class, 'sendCode'])->middleware('throttle:10,1');
    Route::get('login/verify', [LoginController::class, 'showVerify'])->name('login.verify');
    Route::post('login/verify', [LoginController::class, 'verify'])->middleware('throttle:10,1');
});

Route::middleware(['auth', 'tenant'])->group(function () {
    Route::post('logout', [LoginController::class, 'logout'])->name('logout');

    // Sign-up and profile (also before Nexora approves)
    Route::get('register', [ProfileController::class, 'showRegister'])->name('register');
    Route::put('register', [ProfileController::class, 'register']);
    Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::get('profile/photo', [ProfileController::class, 'photo'])->name('profile.photo');
    Route::get('profile/logo', [ProfileController::class, 'logo'])->name('profile.logo');
    Route::post('profile/email/send-code', [ProfileController::class, 'sendEmailCode'])->middleware('throttle:6,1')->name('profile.email.send');
    Route::post('profile/email/verify', [ProfileController::class, 'verifyEmail'])->middleware('throttle:10,1')->name('profile.email.verify');
    Route::post('profile/sms-sender', [ProfileController::class, 'requestSender'])->name('profile.sender');
    Route::get('waiting', [ProfileController::class, 'waiting'])->name('waiting');
    Route::post('notices/{notice}/read', [ProfileController::class, 'readNotice'])->whereNumber('notice')->name('notices.read');

    Route::middleware('approved')->group(function () {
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

// 2nd step every admin login: code by email
Route::middleware('auth')->prefix('admin')->name('admin.')->group(function () {
    Route::get('verify', [AdminLoginController::class, 'show'])->name('verify');
    Route::post('verify', [AdminLoginController::class, 'verify'])->middleware('throttle:10,1');
    Route::post('verify/send', [AdminLoginController::class, 'send'])->middleware('throttle:5,1')->name('verify.send');
});

Route::middleware(['auth', 'super.admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [TutorCardController::class, 'index'])->name('index');
    Route::get('tutors/{tenant}', [TutorCardController::class, 'show'])->name('tutors.show');
    Route::put('tutors/{tenant}/prefix', [TutorCardController::class, 'prefix'])->name('tutors.prefix');
    Route::post('tutors/{tenant}/design', [TutorCardController::class, 'design'])->name('tutors.design');
    Route::post('tutors/{tenant}/cards', [TutorCardController::class, 'generate'])->name('tutors.cards');
    Route::get('tutors/{tenant}/cards/download', [TutorCardController::class, 'download'])->name('tutors.cards.download');
    Route::post('tutors/{tenant}/cards/printed', [TutorCardController::class, 'printed'])->name('tutors.cards.printed');

    Route::post('tutors/{tenant}/status', [TutorController::class, 'status'])->name('tutors.status');
    Route::post('tutors/{tenant}/sender', [TutorController::class, 'sender'])->name('tutors.sender');
    Route::post('tutors/{tenant}/notices', [TutorController::class, 'notice'])->name('tutors.notices');
    Route::get('tutors/{tenant}/logo', [TutorController::class, 'logo'])->name('tutors.logo');
    Route::get('settings', [TutorController::class, 'settings'])->name('settings');
    Route::put('settings', [TutorController::class, 'saveSettings'])->name('settings.save');
});
