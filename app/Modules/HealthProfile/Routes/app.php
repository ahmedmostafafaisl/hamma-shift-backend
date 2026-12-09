<?php

declare(strict_types=1);

use App\Modules\HealthProfile\Http\Controllers\App\CatalogController;
use App\Modules\HealthProfile\Http\Controllers\App\EmergencyContactController;
use App\Modules\HealthProfile\Http\Controllers\App\HealthProfileController;
use Illuminate\Support\Facades\Route;

// /api/v1/app/... — docs/api/health-profile.md §4.

Route::get('health/catalog', [CatalogController::class, 'show'])->name('health.catalog');

// ADR-007: personal and health data, never cached.
Route::middleware(['auth:sanctum', 'no-store'])->prefix('me')->name('health.')->group(function (): void {
    Route::get('health-profile', [HealthProfileController::class, 'show'])->name('profile.show');
    Route::put('health-profile', [HealthProfileController::class, 'update'])->name('profile.update');
    Route::delete('health-profile', [HealthProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('emergency-contacts', [EmergencyContactController::class, 'index'])->name('contacts.index');
    Route::post('emergency-contacts', [EmergencyContactController::class, 'store'])->name('contacts.store');
    Route::patch('emergency-contacts/{contact}', [EmergencyContactController::class, 'update'])->name('contacts.update');
    Route::delete('emergency-contacts/{contact}', [EmergencyContactController::class, 'destroy'])->name('contacts.destroy');
});
