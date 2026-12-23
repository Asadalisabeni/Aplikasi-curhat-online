<?php

use App\Modules\Booking\Http\Controllers\AppointmentController;
use App\Modules\Booking\Http\Controllers\AvailabilityQueryController;
use App\Modules\Booking\Http\Controllers\ProAppointmentController;
use App\Modules\Booking\Http\Controllers\ProCancelController;
use App\Modules\Booking\Http\Controllers\ProRescheduleController;
use Illuminate\Support\Facades\Route;

Route::get('professionals/{professionalId}/availability', AvailabilityQueryController::class)
    ->whereUuid('professionalId')->middleware('throttle:60,1');

Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
    Route::get('appointments', [AppointmentController::class, 'index']);
    Route::post('appointments', [AppointmentController::class, 'store'])->middleware(['throttle:20,1', 'idempotent']);
    Route::get('appointments/{appointmentId}', [AppointmentController::class, 'show'])->whereUuid('appointmentId');
    Route::post('appointments/{appointmentId}/cancel', [AppointmentController::class, 'cancel'])->whereUuid('appointmentId')->middleware('idempotent');

    Route::post('appointments/{appointmentId}/reschedule', [AppointmentController::class, 'reschedule'])->whereUuid('appointmentId')->middleware(['throttle:10,1', 'idempotent']);
    Route::post('pro/appointments/{appointmentId}/reschedule', ProRescheduleController::class)->whereUuid('appointmentId')->middleware(['throttle:10,1', 'idempotent']);
    Route::get('pro/appointments', ProAppointmentController::class);
    Route::post('pro/appointments/{appointmentId}/cancel', ProCancelController::class)->whereUuid('appointmentId')->middleware('idempotent');
});
