<?php

declare(strict_types=1);

use App\Modules\Geography\Http\Controllers\App\MapController;
use Illuminate\Support\Facades\Route;

// /api/v1/app/... — docs/api/geography.md §3. Guests allowed.

Route::name('geography.')->group(function (): void {
    // Decision G9: shared caches may keep city and zone layers for 5 minutes.
    Route::middleware('cache.headers:public;max_age=300;etag')->group(function (): void {
        Route::get('cities', [MapController::class, 'cities'])->name('cities');
        Route::get('cities/{city}/zones', [MapController::class, 'zones'])->name('zones');
    });

    Route::get('cities/{city}/points-of-interest', [MapController::class, 'pointsOfInterest'])->name('points-of-interest');
    Route::get('points-of-interest/{id}', [MapController::class, 'pointOfInterest'])->name('point-of-interest');
    Route::get('locate', [MapController::class, 'locate'])->name('locate');
});
