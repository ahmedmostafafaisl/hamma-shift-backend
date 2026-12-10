<?php

declare(strict_types=1);

use App\Modules\Nutrition\Http\Controllers\App\MenuController;
use Illuminate\Support\Facades\Route;

// /api/v1/app/... — docs/api/nutrition.md §3. Guests allowed.

Route::name('nutrition.')->group(function (): void {
    Route::get('outlets/{id}/menu', [MenuController::class, 'menu'])
        ->middleware('cache.headers:public;max_age=60;etag')
        ->name('menu');
    Route::get('menu-items/{id}', [MenuController::class, 'item'])->name('menu-items.show');
    Route::get('products/barcode/{gtin}', [MenuController::class, 'barcode'])->name('products.barcode');
});
