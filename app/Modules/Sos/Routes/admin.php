<?php

declare(strict_types=1);

use App\Modules\Sos\Http\Controllers\Admin\SosOperatorController;
use Illuminate\Support\Facades\Route;

// /api/v1/admin/sos — docs/api/sos.md §4. sos.manage; personal and health data, never cached.

Route::middleware(['dashboard', 'no-store'])->prefix('sos')->name('sos.')->group(function (): void {
    Route::get('/', [SosOperatorController::class, 'index'])->name('queue');
    Route::get('{id}', [SosOperatorController::class, 'show'])->whereUlid('id')->name('show');
    Route::get('{id}/medical-snapshot', [SosOperatorController::class, 'medical'])->whereUlid('id')->name('medical');
    Route::post('{id}/acknowledge', [SosOperatorController::class, 'acknowledge'])->whereUlid('id')->name('acknowledge');
    Route::post('{id}/notes', [SosOperatorController::class, 'note'])->whereUlid('id')->name('notes');
    Route::post('{id}/close', [SosOperatorController::class, 'close'])->whereUlid('id')->name('close');
});
