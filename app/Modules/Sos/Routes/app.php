<?php

declare(strict_types=1);

use App\Modules\Sos\Http\Controllers\App\SosController;
use Illuminate\Support\Facades\Route;

// /api/v1/app/me/sos — docs/api/sos.md §3. Owner only, never cached.

Route::middleware(['auth:sanctum', 'no-store'])->prefix('me/sos')->name('sos.')->group(function (): void {
    Route::post('/', [SosController::class, 'store'])->middleware('idempotent:sos')->name('store');
    Route::get('/', [SosController::class, 'index'])->name('index');
    Route::get('current', [SosController::class, 'current'])->name('current');
    Route::get('{id}', [SosController::class, 'show'])->whereUlid('id')->name('show');
    Route::post('{id}/locations', [SosController::class, 'location'])->whereUlid('id')->name('locations');
    Route::post('{id}/cancel', [SosController::class, 'cancel'])->whereUlid('id')->name('cancel');
});
