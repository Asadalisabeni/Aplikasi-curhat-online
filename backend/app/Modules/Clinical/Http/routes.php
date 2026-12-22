<?php

use App\Modules\Clinical\Http\Controllers\ClinicalController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
    Route::prefix('pro/sessions/{sessionId}')->whereUuid('sessionId')->group(function (): void {
        Route::get('note', [ClinicalController::class, 'note']);
        Route::put('note', [ClinicalController::class, 'saveNote'])->middleware('throttle:60,1');
        Route::get('summary', [ClinicalController::class, 'summary']);
        Route::put('summary', [ClinicalController::class, 'saveSummary'])->middleware('throttle:60,1');
        Route::post('summary/share', [ClinicalController::class, 'shareSummary']);
    });
    Route::get('sessions/{sessionId}/summary', [ClinicalController::class, 'clientSummary'])->whereUuid('sessionId');
});
