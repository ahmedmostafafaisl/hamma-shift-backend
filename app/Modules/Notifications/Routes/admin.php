<?php

declare(strict_types=1);

use App\Modules\Notifications\Http\Controllers\Admin\BroadcastController;
use Illuminate\Support\Facades\Route;

// /api/v1/admin/... — docs/api/notifications.md §5. Permissions notifications.send / notifications.safety.

Route::middleware('dashboard')->name('notifications.')->group(function (): void {
    Route::get('broadcasts', [BroadcastController::class, 'index'])->name('broadcasts.index');
    Route::post('broadcasts', [BroadcastController::class, 'store'])->name('broadcasts.store');
    Route::get('broadcasts/{id}', [BroadcastController::class, 'show'])->name('broadcasts.show');
    Route::patch('broadcasts/{id}', [BroadcastController::class, 'update'])->name('broadcasts.update');
    Route::post('broadcasts/{id}/send', [BroadcastController::class, 'send'])->name('broadcasts.send');
    Route::post('broadcasts/{id}/cancel', [BroadcastController::class, 'cancel'])->name('broadcasts.cancel');
    Route::post('broadcasts/{id}/test', [BroadcastController::class, 'test'])->name('broadcasts.test');
});
