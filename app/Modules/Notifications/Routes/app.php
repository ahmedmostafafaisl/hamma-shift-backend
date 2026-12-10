<?php

declare(strict_types=1);

use App\Modules\Notifications\Http\Controllers\App\InboxController;
use Illuminate\Support\Facades\Route;

// /api/v1/app/me/... — docs/api/notifications.md §4. Owner only, never cached.

Route::middleware(['auth:sanctum', 'no-store'])->prefix('me')->name('notifications.')->group(function (): void {
    Route::get('notifications', [InboxController::class, 'index'])->name('index');
    Route::get('notifications/unread-count', [InboxController::class, 'unreadCount'])->name('unread-count');
    Route::post('notifications/read-all', [InboxController::class, 'readAll'])->name('read-all');
    Route::post('notifications/{id}/read', [InboxController::class, 'read'])->name('read');
    Route::delete('notifications/{id}', [InboxController::class, 'destroy'])->name('destroy');
    Route::get('notification-preferences', [InboxController::class, 'preferences'])->name('preferences.show');
    Route::put('notification-preferences', [InboxController::class, 'updatePreferences'])->name('preferences.update');
});
