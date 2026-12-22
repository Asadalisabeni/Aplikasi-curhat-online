<?php

use App\Modules\Identity\Http\Controllers\AuthController;
use App\Modules\Identity\Http\Controllers\MeController;
use App\Modules\Identity\Http\Controllers\PhoneVerificationController;
use App\Modules\Identity\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function (): void {
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:identity-register');
    Route::post('register/verify', [AuthController::class, 'verifyRegistration'])->middleware('throttle:identity-otp');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:identity-login');
    Route::post('refresh', [AuthController::class, 'refresh'])->middleware('throttle:identity-refresh');
    Route::post('password/forgot', [AuthController::class, 'forgotPassword'])->middleware('throttle:identity-otp');
    Route::post('password/reset', [AuthController::class, 'resetPassword'])->middleware('throttle:identity-otp');
});

Route::middleware(['auth:sanctum', EnsureUserIsActive::class])->group(function (): void {
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::post('auth/phone/send', [PhoneVerificationController::class, 'send'])->middleware('throttle:identity-otp');
    Route::post('auth/phone/verify', [PhoneVerificationController::class, 'verify'])->middleware('throttle:identity-otp');

    Route::get('me', [MeController::class, 'show']);
    Route::get('me/devices', [MeController::class, 'devices']);
    Route::delete('me/devices/{familyId}', [MeController::class, 'revokeDevice'])->whereUuid('familyId');
});
