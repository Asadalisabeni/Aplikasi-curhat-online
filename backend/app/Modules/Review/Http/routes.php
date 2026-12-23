<?php

use App\Modules\Review\Http\Controllers\ReviewController;
use Illuminate\Support\Facades\Route;

Route::get('professionals/{professionalId}/reviews', [ReviewController::class, 'forProfessional'])
    ->whereUuid('professionalId')->middleware('throttle:60,1');

Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
    Route::post('appointments/{appointmentId}/review', [ReviewController::class, 'store'])
        ->whereUuid('appointmentId')->middleware(['throttle:10,1', 'idempotent']);
    Route::get('appointments/{appointmentId}/review', [ReviewController::class, 'show'])->whereUuid('appointmentId');
    Route::get('pro/reviews', [ReviewController::class, 'mine']);
    Route::post('pro/reviews/{reviewId}/report', [ReviewController::class, 'report'])
        ->whereUuid('reviewId')->middleware(['throttle:10,1', 'idempotent']);
});
