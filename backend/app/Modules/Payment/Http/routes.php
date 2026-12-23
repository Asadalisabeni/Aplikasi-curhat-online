<?php

use App\Modules\Payment\Http\Controllers\CheckoutController;
use App\Modules\Payment\Http\Controllers\ProEarningsController;
use App\Modules\Payment\Http\Controllers\XenditWebhookController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
    Route::post('appointments/{appointmentId}/checkout', [CheckoutController::class, 'store'])
        ->whereUuid('appointmentId')->middleware(['throttle:20,1', 'idempotent']);
    Route::get('appointments/{appointmentId}/payment', [CheckoutController::class, 'show'])
        ->whereUuid('appointmentId')->middleware('throttle:60,1');

    Route::get('pro/earnings', [ProEarningsController::class, 'show']);
    Route::get('pro/payout-account', [ProEarningsController::class, 'payoutAccount']);
    Route::put('pro/payout-account', [ProEarningsController::class, 'savePayoutAccount'])->middleware('throttle:10,1');
    Route::get('pro/withdrawals', [ProEarningsController::class, 'withdrawals']);
    Route::post('pro/withdrawals', [ProEarningsController::class, 'requestWithdrawal'])->middleware(['throttle:10,1', 'idempotent']);
});

// Authenticated by Xendit's x-callback-token header, not by a user session.
Route::post('payments/xendit/webhook', XenditWebhookController::class)->middleware('throttle:600,1');
