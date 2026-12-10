<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CategoryTypeController;
use App\Http\Controllers\Api\V1\ClassController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1  (prefix: /api/v1)
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {

    // Login (no token yet). Per-IP limit on top of the per-number OTP limit.
    Route::prefix('auth/otp')->middleware('throttle:10,1')->group(function () {
        Route::post('request', [AuthController::class, 'requestOtp']);
        Route::post('verify', [AuthController::class, 'verifyOtp']);
    });

    // Logged in + tenant resolved
    Route::middleware(['auth:sanctum', 'tenant', 'throttle:120,1'])->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::put('me', [AuthController::class, 'update']);
        Route::post('auth/logout', [AuthController::class, 'logout']);

        Route::get('category-types', [CategoryTypeController::class, 'index']);
        Route::post('category-types', [CategoryTypeController::class, 'store']);
        Route::delete('category-types/{categoryType}', [CategoryTypeController::class, 'destroy'])->whereNumber('categoryType');

        Route::get('classes', [ClassController::class, 'index']);
        Route::post('classes', [ClassController::class, 'store']);
        Route::get('classes/{class}', [ClassController::class, 'show'])->whereNumber('class');
        Route::delete('classes/{class}', [ClassController::class, 'destroy'])->whereNumber('class');
    });
});
