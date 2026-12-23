<?php

use App\Modules\Identity\Http\Controllers\AuthController;
use App\Modules\Identity\Http\Controllers\DataRightsController;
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
    Route::post('account-deletion/cancel', [DataRightsController::class, 'cancelDeletion'])->middleware('throttle:identity-login');
});

Route::middleware(['auth:sanctum', EnsureUserIsActive::class])->group(function (): void {
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::post('auth/phone/send', [PhoneVerificationController::class, 'send'])->middleware('throttle:identity-otp');
    Route::post('auth/phone/verify', [PhoneVerificationController::class, 'verify'])->middleware('throttle:identity-otp');

    Route::get('me', [MeController::class, 'show']);
    Route::get('me/devices', [MeController::class, 'devices']);
    Route::delete('me/devices/{familyId}', [MeController::class, 'revokeDevice'])->whereUuid('familyId');

    Route::get('me/data-exports', [DataRightsController::class, 'exports']);
    Route::post('me/data-exports', [DataRightsController::class, 'requestExport'])->middleware('throttle:5,60');
    Route::get('me/data-exports/{exportId}/download', [DataRightsController::class, 'download'])->whereUuid('exportId')->middleware('throttle:10,60');
    Route::get('me/account-deletion', [DataRightsController::class, 'deletionInfo']);
    Route::post('me/account-deletion', [DataRightsController::class, 'requestDeletion'])->middleware('throttle:identity-login');
});
