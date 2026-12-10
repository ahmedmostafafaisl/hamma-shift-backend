<?php

declare(strict_types=1);

use App\Modules\Diary\Http\Controllers\App\DiaryDayController;
use App\Modules\Diary\Http\Controllers\App\DiaryEntryController;
use App\Modules\Diary\Http\Controllers\App\DiaryExtrasController;
use Illuminate\Support\Facades\Route;

// /api/v1/app/me/... — docs/api/diary.md §4. Owner only; personal data, never cached.

Route::middleware(['auth:sanctum', 'no-store'])->prefix('me')->name('diary.')->group(function (): void {
    Route::get('diary/entries', [DiaryEntryController::class, 'index'])->name('entries.index');
    Route::post('diary/entries', [DiaryEntryController::class, 'store'])
        ->middleware(['throttle:diary-writes', 'idempotent:diary'])->name('entries.store');
    Route::patch('diary/entries/{entry}', [DiaryEntryController::class, 'update'])->middleware('throttle:diary-writes')->name('entries.update');
    Route::delete('diary/entries/{entry}', [DiaryEntryController::class, 'destroy'])->middleware('throttle:diary-writes')->name('entries.destroy');

    Route::get('diary/days', [DiaryDayController::class, 'index'])->name('days.index');
    Route::get('diary/days/{date}', [DiaryDayController::class, 'show'])
        ->where('date', '\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])')->name('days.show');
    Route::get('diary/recent', [DiaryExtrasController::class, 'recent'])->name('recent');
    Route::get('diary/settings', [DiaryExtrasController::class, 'showSettings'])->name('settings.show');
    Route::put('diary/settings', [DiaryExtrasController::class, 'updateSettings'])->name('settings.update');

    Route::post('water', [DiaryExtrasController::class, 'storeWater'])
        ->middleware(['throttle:diary-writes', 'idempotent:diary'])->name('water.store');
    Route::delete('water/{entry}', [DiaryExtrasController::class, 'destroyWater'])->middleware('throttle:diary-writes')->name('water.destroy');
});
