<?php

use App\Modules\Professional\Http\Controllers\ApplicationController;
use App\Modules\Professional\Http\Controllers\CredentialController;
use App\Modules\Professional\Http\Controllers\DiscoveryController;
use App\Modules\Professional\Http\Controllers\OfferingController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:60,1')->group(function (): void {
    Route::get('professionals', [DiscoveryController::class, 'index']);
    Route::get('professionals/{professionalId}', [DiscoveryController::class, 'show'])->whereUuid('professionalId');
    Route::get('categories', [DiscoveryController::class, 'categories']);
    Route::get('specializations', [DiscoveryController::class, 'specializations']);
});

Route::middleware(['auth:sanctum', 'active'])->prefix('pro')->group(function (): void {
    Route::get('application', [ApplicationController::class, 'show']);
    Route::post('application', [ApplicationController::class, 'store'])->middleware('throttle:10,60');
    Route::patch('application', [ApplicationController::class, 'update']);
    Route::post('application/submit', [ApplicationController::class, 'submit']);
    Route::patch('status', [ApplicationController::class, 'status']);

    Route::post('credentials', [CredentialController::class, 'store'])->middleware('throttle:20,60');
    Route::delete('credentials/{credentialId}', [CredentialController::class, 'destroy'])->whereUuid('credentialId');

    Route::get('offerings', [OfferingController::class, 'index']);
    Route::put('offerings', [OfferingController::class, 'replace']);
});
