<?php

declare(strict_types=1);

use App\Modules\Outlets\Http\Controllers\App\DirectoryController;
use Illuminate\Support\Facades\Route;

// /api/v1/app/... — docs/api/outlets.md §4. Guests allowed.

Route::name('outlets.')->group(function (): void {
    Route::get('branches', [DirectoryController::class, 'branches'])->name('branches.index');
    Route::get('branches/{id}', [DirectoryController::class, 'branch'])->name('branches.show');
    Route::get('cities/{city}/outlets', [DirectoryController::class, 'cityOutlets'])->name('cities.outlets');
    Route::get('outlets/{id}', [DirectoryController::class, 'outlet'])->name('outlets.show');
});
