<?php

use App\Modules\Scheduling\Http\Controllers\AvailabilityController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active'])->prefix('pro/availability')->group(function (): void {
    Route::get('rules', [AvailabilityController::class, 'rules']);
    Route::put('rules', [AvailabilityController::class, 'replaceRules']);
    Route::get('exceptions', [AvailabilityController::class, 'exceptions']);
    Route::post('exceptions', [AvailabilityController::class, 'addException']);
    Route::delete('exceptions/{exceptionId}', [AvailabilityController::class, 'removeException'])->whereUuid('exceptionId');
});
