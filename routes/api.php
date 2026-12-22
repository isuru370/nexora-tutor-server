<?php

use App\Http\Controllers\Api\V1\AttendanceController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CardReplaceController;
use App\Http\Controllers\Api\V1\AdmissionController;
use App\Http\Controllers\Api\V1\CategoryTypeController;
use App\Http\Controllers\Api\V1\ReceiptController;
use App\Http\Controllers\Api\V1\SessionController;
use App\Http\Controllers\Api\V1\ClassController;
use App\Http\Controllers\Api\V1\ClassFeeController;
use App\Http\Controllers\Api\V1\ExpenseController;
use App\Http\Controllers\Api\V1\EnrollmentController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\StudentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1  (prefix: /api/v1)
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {

    // Login (no token yet). Per-IP limit on top of the per-number OTP limit.
    Route::prefix('auth/otp')->middleware('throttle:login-code')->group(function () {
        Route::post('request', [AuthController::class, 'requestOtp']);
        Route::post('verify', [AuthController::class, 'verifyOtp']);
    });

    // Logged in (also before Nexora approves: profile, email, waiting)
    Route::middleware(['auth:sanctum', 'tenant', 'throttle:120,1'])->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);

        Route::get('me', [ProfileController::class, 'show']);
        Route::put('me', [ProfileController::class, 'update']);
        Route::post('me/register', [ProfileController::class, 'register']);
        Route::get('me/photo', [ProfileController::class, 'photo']);
        Route::post('me/photo', [ProfileController::class, 'savePhoto']);
        Route::delete('me/photo', [ProfileController::class, 'deletePhoto']);
        Route::get('me/logo', [ProfileController::class, 'logo']);
        Route::post('me/logo', [ProfileController::class, 'saveLogo']);
        Route::delete('me/logo', [ProfileController::class, 'deleteLogo']);
        Route::post('me/email/send-code', [ProfileController::class, 'sendEmailCode'])->middleware('throttle:send-code');
        Route::post('me/email/verify', [ProfileController::class, 'verifyEmail'])->middleware('throttle:check-code');
        // Delete my account (Google Play rule)
        Route::post('me/delete-account', [\App\Http\Controllers\AccountController::class, 'apiRequest'])->middleware('throttle:send-code');
        Route::post('me/delete-account/cancel', [\App\Http\Controllers\AccountController::class, 'apiCancel']);
        Route::post('me/notices/{notice}/read', [ProfileController::class, 'readNotice'])->whereNumber('notice');

        // Approved tutors only (403 with "stage" otherwise)
        Route::middleware('approved')->group(function () {
            // SMS sender ID: accept the prices, then the bank receipt
            Route::post('me/sms-sender', [ProfileController::class, 'requestSender']);
            Route::post('me/sms-sender/receipt', [ProfileController::class, 'uploadReceipt'])->middleware('throttle:receipt');
            Route::put('me/settings', [ProfileController::class, 'settings']);

            // SMS balance and top-up
            Route::get('me/sms', [ProfileController::class, 'sms']);
            Route::post('me/sms/topup', [ProfileController::class, 'smsTopup'])->middleware('throttle:receipt');

            // Admissions and receipts
            Route::get('admissions/unpaid', [ReceiptController::class, 'unpaid']);
            Route::get('admissions', [AdmissionController::class, 'index']);
            Route::post('admissions', [AdmissionController::class, 'store']);
            Route::put('admissions/{admission}', [AdmissionController::class, 'update'])->whereNumber('admission');
            Route::get('students/{student}/admissions', [ReceiptController::class, 'studentAdmissions'])->whereNumber('student');
            Route::post('receipts/admissions', [ReceiptController::class, 'payAdmissions']);
            Route::post('receipts/class-fees', [ClassFeeController::class, 'pay']);
            Route::get('fees', [ClassFeeController::class, 'all']);
            Route::get('dashboard', \App\Http\Controllers\Api\V1\DashboardController::class);
            Route::get('reports/class', [\App\Http\Controllers\Api\V1\ReportController::class, 'classMonth']);
            Route::get('reports/fee-summary', [\App\Http\Controllers\Api\V1\ReportController::class, 'feeSummary']);
            Route::get('reports/monthly-profit', [\App\Http\Controllers\Api\V1\ReportController::class, 'monthlyProfit']);
            Route::get('reports/day-attendance', [\App\Http\Controllers\Api\V1\ReportController::class, 'dayAttendance']);
            Route::get('reports/class-attendance', [\App\Http\Controllers\Api\V1\ReportController::class, 'classAttendance']);
            Route::get('reports/day-collection', [\App\Http\Controllers\Api\V1\ReportController::class, 'dayCollection']);
            Route::get('reports/file', \App\Http\Controllers\Api\V1\ReportFileController::class)->middleware('throttle:30,1');
            Route::post('web-link', [\App\Http\Controllers\AppLinkController::class, 'create'])->middleware('throttle:30,1');
            Route::get('expenses', [ExpenseController::class, 'index']);
            Route::post('expenses', [ExpenseController::class, 'store']);
            Route::put('expenses/{expense}', [ExpenseController::class, 'update'])->whereNumber('expense');
            Route::delete('expenses/{expense}', [ExpenseController::class, 'destroy'])->whereNumber('expense');
            Route::get('students/{student}/fees', [ClassFeeController::class, 'show'])->whereNumber('student');
            Route::post('students/{student}/tutes', [ClassFeeController::class, 'tute'])->whereNumber('student');

            // Replace card: reason + fee (needs internet)
            Route::post('cards/replace', CardReplaceController::class);

            // Schedule: class days (today and later can be changed)
            Route::get('sessions', [SessionController::class, 'index']);
            Route::post('sessions', [SessionController::class, 'store']);
            Route::put('sessions/{session}', [SessionController::class, 'update'])->whereNumber('session');
            Route::post('sessions/{session}/cancel', [SessionController::class, 'cancel'])->whereNumber('session');
            Route::post('sessions/{session}/restore', [SessionController::class, 'restore'])->whereNumber('session');
            Route::put('schedules/{schedule}/weekly', [SessionController::class, 'weekly'])->whereNumber('schedule');

            // QR attendance
            Route::post('attendance/scan', [AttendanceController::class, 'scan']);
            Route::post('attendance', [AttendanceController::class, 'store']);

            // Students in classes
            Route::get('enrollments', [EnrollmentController::class, 'index']);
            Route::post('enrollments', [EnrollmentController::class, 'store']);
            Route::put('enrollments/{enrollment}', [EnrollmentController::class, 'update'])->whereNumber('enrollment');
            Route::get('students/{student}/enrollments', [EnrollmentController::class, 'forStudent'])->whereNumber('student');
            Route::get('receipts', [ReceiptController::class, 'index']);
            Route::get('receipts/{receipt}', [ReceiptController::class, 'show'])->whereNumber('receipt');

            Route::get('category-types', [CategoryTypeController::class, 'index']);
            Route::post('category-types', [CategoryTypeController::class, 'store']);
            Route::delete('category-types/{categoryType}', [CategoryTypeController::class, 'destroy'])->whereNumber('categoryType');

            Route::get('classes', [ClassController::class, 'index']);
            Route::post('classes', [ClassController::class, 'store']);
            Route::get('classes/{class}', [ClassController::class, 'show'])->whereNumber('class');
            Route::put('classes/{class}', [ClassController::class, 'update'])->whereNumber('class');
            Route::delete('classes/{class}', [ClassController::class, 'destroy'])->whereNumber('class');

            Route::get('students', [StudentController::class, 'index']);
            Route::post('students', [StudentController::class, 'store']);
            Route::get('students/card/{number}', [StudentController::class, 'byCard']);
            Route::get('students/{student}', [StudentController::class, 'show'])->whereNumber('student');
            Route::put('students/{student}', [StudentController::class, 'update'])->whereNumber('student');
            Route::post('students/{student}/active', [StudentController::class, 'active'])->whereNumber('student');
            Route::get('students/{student}/photo', [StudentController::class, 'photo'])->whereNumber('student');
            Route::get('students/{student}/history', [StudentController::class, 'history'])->whereNumber('student');
            Route::post('students/{student}/replace-card', [StudentController::class, 'replaceCard'])->whereNumber('student');
        });
    });
});
