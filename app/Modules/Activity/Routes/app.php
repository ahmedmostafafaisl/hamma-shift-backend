<?php

declare(strict_types=1);

use App\Modules\Activity\Http\Controllers\App\ActivityController;
use Illuminate\Support\Facades\Route;

// /api/v1/app/me/activity/... — docs/api/activity.md §3. Owner only, never cached.

$date = '\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])';

Route::middleware(['auth:sanctum', 'no-store'])->prefix('me/activity')->name('activity.')->group(function () use ($date): void {
    Route::post('sync', [ActivityController::class, 'sync'])->middleware(['throttle:activity-writes', 'idempotent:activity'])->name('sync');
    Route::get('days', [ActivityController::class, 'index'])->name('days.index');
    Route::get('days/{date}', [ActivityController::class, 'show'])->where('date', $date)->name('days.show');
    Route::put('days/{date}/manual', [ActivityController::class, 'updateManual'])->where('date', $date)->middleware('throttle:activity-writes')->name('manual.update');
    Route::delete('days/{date}/manual', [ActivityController::class, 'destroyManual'])->where('date', $date)->middleware('throttle:activity-writes')->name('manual.destroy');
    Route::get('settings', [ActivityController::class, 'settings'])->name('settings.show');
    Route::put('settings', [ActivityController::class, 'updateSettings'])->name('settings.update');
    Route::delete('/', [ActivityController::class, 'destroy'])->name('destroy');
});
