<?php

declare(strict_types=1);

use App\Modules\Geography\Http\Controllers\Admin\CityController;
use App\Modules\Geography\Http\Controllers\Admin\PointOfInterestController;
use App\Modules\Geography\Http\Controllers\Admin\ZoneController;
use Illuminate\Support\Facades\Route;

// /api/v1/admin/... — docs/api/geography.md §4. Permission geography.manage (policies).

Route::middleware('dashboard')->name('geography.')->group(function (): void {
    Route::get('cities', [CityController::class, 'index'])->name('cities.index');
    Route::post('cities', [CityController::class, 'store'])->name('cities.store');
    Route::get('cities/{id}', [CityController::class, 'show'])->name('cities.show');
    Route::patch('cities/{city}', [CityController::class, 'update'])->name('cities.update');
    Route::delete('cities/{id}', [CityController::class, 'destroy'])->name('cities.destroy');

    Route::get('zones', [ZoneController::class, 'index'])->name('zones.index');
    Route::post('zones', [ZoneController::class, 'store'])->name('zones.store');
    Route::get('zones/{id}', [ZoneController::class, 'show'])->name('zones.show');
    Route::patch('zones/{zone}', [ZoneController::class, 'update'])->name('zones.update');
    Route::delete('zones/{id}', [ZoneController::class, 'destroy'])->name('zones.destroy');
    Route::post('zones/{id}/restore', [ZoneController::class, 'restore'])->name('zones.restore');

    Route::get('points-of-interest', [PointOfInterestController::class, 'index'])->name('points-of-interest.index');
    Route::post('points-of-interest', [PointOfInterestController::class, 'store'])->name('points-of-interest.store');
    Route::get('points-of-interest/{id}', [PointOfInterestController::class, 'show'])->name('points-of-interest.show');
    Route::patch('points-of-interest/{point}', [PointOfInterestController::class, 'update'])->name('points-of-interest.update');
    Route::delete('points-of-interest/{id}', [PointOfInterestController::class, 'destroy'])->name('points-of-interest.destroy');
    Route::post('points-of-interest/{id}/restore', [PointOfInterestController::class, 'restore'])->name('points-of-interest.restore');
});
