<?php

use App\Modules\Safety\Http\Controllers\SafetyController;
use Illuminate\Support\Facades\Route;

Route::get('safety/resources', [SafetyController::class, 'resources'])->middleware('throttle:60,1');

Route::middleware(['auth:sanctum', 'active'])->prefix('sessions/{sessionId}')->whereUuid('sessionId')->group(function (): void {
    Route::post('incidents', [SafetyController::class, 'raiseIncident'])->middleware('throttle:20,1');
    Route::post('reports', [SafetyController::class, 'report'])->middleware('throttle:10,1');
});
