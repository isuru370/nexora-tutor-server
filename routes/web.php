<?php

use App\Http\Controllers\Admin\AdminLoginController;
use App\Http\Controllers\Admin\SmsPaymentController;
use App\Http\Controllers\Admin\TutorCardController;
use App\Http\Controllers\Admin\TutorController;
use App\Http\Controllers\Web\AdmissionController;
use App\Http\Controllers\Web\AttendanceController;
use App\Http\Controllers\Web\CardReplaceController;
use App\Http\Controllers\Web\ClassController;
use App\Http\Controllers\Web\ClassFeeController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\EnrollmentController;
use App\Http\Controllers\Web\ExpenseController;
use App\Http\Controllers\Web\LoginController;
use App\Http\Controllers\Web\ProfileController;
use App\Http\Controllers\Web\ReceiptController;
use App\Http\Controllers\Web\ReportController;
use App\Http\Controllers\Web\ScheduleController;
use App\Http\Controllers\Web\SettingsController;
use App\Http\Controllers\Web\SmsSenderController;
use App\Http\Controllers\Web\StudentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Teacher web panel (Blade + Tailwind CSS)
|--------------------------------------------------------------------------
*/

// Home: the public page for visitors; a logged-in tutor goes to the dashboard
Route::get('/', fn () => match (true) {
    ! auth()->check() => view('home'),
    auth()->user()->isSuperAdmin() => redirect()->route('admin.index'),
    default => redirect()->route('dashboard'),
})->name('home');

// Public pages (Google Play): privacy policy, how to delete an account
Route::get('privacy', [\App\Http\Controllers\AccountController::class, 'privacy'])->name('privacy');
Route::get('delete-account', [\App\Http\Controllers\AccountController::class, 'deletePage'])->name('delete-account');

// The phone app opens a web report (link made by POST /api/v1/web-link)
Route::get('app/open', [\App\Http\Controllers\AppLinkController::class, 'open'])->middleware(['signed:relative', 'throttle:30,1'])->name('app.open');

Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'show'])->name('login');
    Route::post('login', [LoginController::class, 'sendCode'])->middleware('throttle:login-code');
    Route::get('login/verify', [LoginController::class, 'showVerify'])->name('login.verify');
    Route::post('login/verify', [LoginController::class, 'verify'])->middleware('throttle:login-code');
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
    Route::post('profile/email/send-code', [ProfileController::class, 'sendEmailCode'])->middleware('throttle:send-code')->name('profile.email.send');
    Route::post('profile/email/verify', [ProfileController::class, 'verifyEmail'])->middleware('throttle:check-code')->name('profile.email.verify');
    Route::post('profile/delete-account', [\App\Http\Controllers\AccountController::class, 'webRequest'])->middleware('throttle:send-code')->name('profile.delete');
    Route::post('profile/delete-account/cancel', [\App\Http\Controllers\AccountController::class, 'webCancel'])->name('profile.delete.cancel');
    Route::get('waiting', [ProfileController::class, 'waiting'])->name('waiting');
    Route::post('notices/{notice}/read', [ProfileController::class, 'readNotice'])->whereNumber('notice')->name('notices.read');

    Route::middleware('approved')->group(function () {
        // SMS sender ID: prices -> accept -> bank details + receipt
        Route::get('sms-sender', [SmsSenderController::class, 'show'])->name('sender.show');
        Route::post('sms-sender', [SmsSenderController::class, 'start'])->name('sender.start');
        Route::get('sms-sender/pay', [SmsSenderController::class, 'pay'])->name('sender.pay');
        Route::post('sms-sender/receipt', [SmsSenderController::class, 'upload'])->middleware('throttle:receipt')->name('sender.receipt');

        // SMS balance and top-up (bank receipt, Nexora checks)
        Route::get('sms', [\App\Http\Controllers\Web\SmsTopupController::class, 'index'])->name('sms.index');
        Route::post('sms/topup', [\App\Http\Controllers\Web\SmsTopupController::class, 'store'])->middleware('throttle:receipt')->name('sms.topup');

        Route::get('dashboard', DashboardController::class)->name('dashboard');

        // QR attendance (camera or USB scanner)
        Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance.index');
        Route::post('attendance/scan', [AttendanceController::class, 'scan'])->name('attendance.scan');
        Route::post('attendance', [AttendanceController::class, 'store'])->name('attendance.store');
        Route::get('settings', [SettingsController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');

        // Schedule (class days): today and later can change
        Route::get('schedule', [ScheduleController::class, 'index'])->name('schedule.index');
        Route::get('schedule/export', [ScheduleController::class, 'export'])->name('schedule.export');
        Route::post('schedule', [ScheduleController::class, 'store'])->name('schedule.store');
        Route::put('schedule/{session}', [ScheduleController::class, 'update'])->whereNumber('session')->name('schedule.update');
        Route::post('schedule/{session}/cancel', [ScheduleController::class, 'cancel'])->whereNumber('session')->name('schedule.cancel');
        Route::post('schedule/{session}/restore', [ScheduleController::class, 'restore'])->whereNumber('session')->name('schedule.restore');
        Route::put('schedule/weekly/{schedule}', [ScheduleController::class, 'weekly'])->whereNumber('schedule')->name('schedule.weekly');

        Route::get('classes', [ClassController::class, 'index'])->name('classes.index');
        Route::get('classes/create', [ClassController::class, 'create'])->name('classes.create');
        Route::get('classes/export', [ClassController::class, 'export'])->name('classes.export');
        Route::post('classes', [ClassController::class, 'store'])->name('classes.store');
        Route::get('classes/{class}', [ClassController::class, 'show'])->whereNumber('class')->name('classes.show');
        Route::delete('classes/{class}', [ClassController::class, 'destroy'])->whereNumber('class')->name('classes.destroy');

        Route::get('students', [StudentController::class, 'index'])->name('students.index');
        Route::get('students/create', [StudentController::class, 'create'])->name('students.create');
        Route::get('students/find', [StudentController::class, 'find'])->name('students.find');
        Route::get('students/export', [StudentController::class, 'export'])->name('students.export');
        Route::post('students', [StudentController::class, 'store'])->name('students.store');
        Route::get('students/{student}', [StudentController::class, 'show'])->whereNumber('student')->name('students.show');
        Route::get('students/{student}/edit', [StudentController::class, 'edit'])->whereNumber('student')->name('students.edit');
        Route::put('students/{student}', [StudentController::class, 'update'])->whereNumber('student')->name('students.update');
        Route::post('students/{student}/active', [StudentController::class, 'active'])->whereNumber('student')->name('students.active');
        Route::get('students/{student}/photo', [StudentController::class, 'photo'])->whereNumber('student')->name('students.photo');

        // Replace a card (needs the old card, the new card, a reason; fee or free)
        Route::get('cards/replace', [CardReplaceController::class, 'create'])->name('cards.replace');
        Route::post('cards/replace', [CardReplaceController::class, 'store'])->name('cards.replace.store');
        Route::get('cards/report', [CardReplaceController::class, 'report'])->name('cards.report');
        Route::get('cards/report/export', [CardReplaceController::class, 'exportReport'])->name('cards.report.export');

        // Add to class
        Route::get('add-to-class', [EnrollmentController::class, 'quick'])->name('enrollments.quick');
        Route::get('students/{student}/classes', [EnrollmentController::class, 'create'])->whereNumber('student')->name('enrollments.create');
        Route::post('students/{student}/classes', [EnrollmentController::class, 'store'])->whereNumber('student')->name('enrollments.store');

        // Admissions and receipts
        Route::get('admissions', [AdmissionController::class, 'index'])->name('admissions.index');
        Route::post('admissions', [AdmissionController::class, 'store'])->name('admissions.store');
        Route::put('admissions/{admission}', [AdmissionController::class, 'update'])->whereNumber('admission')->name('admissions.update');
        Route::post('students/{student}/admissions', [ReceiptController::class, 'payAdmissions'])->whereNumber('student')->name('students.admissions.pay');
        // Reports: class attendance & fees, monthly income, daily attendance, daily income
        Route::get('reports/{tab?}', [ReportController::class, 'show'])->whereIn('tab', array_keys(ReportController::TABS))->name('reports.show');

        // Expenses (taken off the income in reports)
        Route::get('expenses', [ExpenseController::class, 'index'])->name('expenses.index');
        Route::post('expenses', [ExpenseController::class, 'store'])->name('expenses.store');
        Route::put('expenses/{expense}', [ExpenseController::class, 'update'])->whereNumber('expense')->name('expenses.update');
        Route::delete('expenses/{expense}', [ExpenseController::class, 'destroy'])->whereNumber('expense')->name('expenses.destroy');

        // Class fees
        Route::get('payments', [ClassFeeController::class, 'index'])->name('payments.index');
        Route::post('payments', [ClassFeeController::class, 'store'])->name('payments.store');
        Route::get('payments/student/{student}', [ClassFeeController::class, 'student'])->whereNumber('student')->name('payments.student');
        Route::post('payments/student/{student}/tute', [ClassFeeController::class, 'tute'])->whereNumber('student')->name('payments.tute');
        Route::get('receipts', [ReceiptController::class, 'index'])->name('receipts.index');
        Route::get('receipts/export', [ReceiptController::class, 'exportReceipts'])->name('receipts.export');
        Route::get('receipts/{receipt}', [ReceiptController::class, 'show'])->whereNumber('receipt')->name('receipts.show');
        Route::post('receipts/{receipt}/cancel', [ReceiptController::class, 'cancel'])->whereNumber('receipt')->name('receipts.cancel');
        Route::get('unpaid-admissions', [ReceiptController::class, 'unpaid'])->name('unpaid.index');
        Route::get('unpaid-admissions/export', [ReceiptController::class, 'export'])->name('unpaid.export');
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
    Route::post('verify', [AdminLoginController::class, 'verify'])->middleware('throttle:check-code');
    Route::post('verify/send', [AdminLoginController::class, 'send'])->middleware('throttle:send-code')->name('verify.send');
});

Route::middleware(['auth', 'super.admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [TutorCardController::class, 'index'])->name('index');
    Route::get('tutors/{tenant}', [TutorCardController::class, 'show'])->name('tutors.show');
    Route::put('tutors/{tenant}/prefix', [TutorCardController::class, 'prefix'])->name('tutors.prefix');
    Route::post('tutors/{tenant}/design', [TutorCardController::class, 'design'])->name('tutors.design');
    Route::post('tutors/{tenant}/cards/download', [TutorCardController::class, 'download'])->name('tutors.cards.download');

    Route::post('tutors/{tenant}/status', [TutorController::class, 'status'])->name('tutors.status');
    Route::post('tutors/{tenant}/purge', [\App\Http\Controllers\AccountController::class, 'purge'])->name('tutors.purge');
    Route::post('tutors/{tenant}/sender', [TutorController::class, 'sender'])->name('tutors.sender');
    Route::post('tutors/{tenant}/notices', [TutorController::class, 'notice'])->name('tutors.notices');
    Route::get('tutors/{tenant}/logo', [TutorController::class, 'logo'])->name('tutors.logo');
    Route::get('sms-payments', [SmsPaymentController::class, 'index'])->name('payments.index');
    Route::get('sms-payments/{payment}/receipt', [SmsPaymentController::class, 'receipt'])->name('payments.receipt');
    Route::post('sms-payments/{payment}', [SmsPaymentController::class, 'review'])->name('payments.review');
    Route::get('sms-topups/{topup}/receipt', [SmsPaymentController::class, 'topupReceipt'])->name('topups.receipt');
    Route::post('sms-topups/{topup}', [SmsPaymentController::class, 'reviewTopup'])->name('topups.review');
    Route::get('settings', [TutorController::class, 'settings'])->name('settings');
    Route::put('settings', [TutorController::class, 'saveSettings'])->name('settings.save');
});
