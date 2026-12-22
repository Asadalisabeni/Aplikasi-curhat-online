<?php

use App\Modules\Consultation\Http\Controllers\ConsultationController;
use App\Modules\Consultation\Http\Controllers\LiveKitWebhookController;
use App\Modules\Consultation\Http\Controllers\MessageController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active'])->prefix('consultations/{appointmentId}')->whereUuid('appointmentId')->group(function (): void {
    Route::get('/', [ConsultationController::class, 'show']);
    Route::post('join', [ConsultationController::class, 'join'])->middleware('throttle:30,1');
    Route::post('end', [ConsultationController::class, 'end']);
    Route::get('messages', [MessageController::class, 'index']);
    Route::post('messages', [MessageController::class, 'store'])->middleware('throttle:60,1');
});

// Signed by LiveKit (JWT in Authorization); no user session.
Route::post('rtc/livekit/webhook', LiveKitWebhookController::class)->middleware('throttle:600,1');
