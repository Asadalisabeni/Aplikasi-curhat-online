<?php

use App\Modules\Notification\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active'])->prefix('me')->group(function (): void {
    Route::get('notifications', [NotificationController::class, 'index']);
    Route::post('notifications/read-all', [NotificationController::class, 'readAll']);
    Route::post('notifications/{notificationId}/read', [NotificationController::class, 'read'])->whereUuid('notificationId');
    Route::post('push-devices', [NotificationController::class, 'registerDevice'])->middleware('throttle:20,1');
    Route::delete('push-devices', [NotificationController::class, 'removeDevice']);
});
