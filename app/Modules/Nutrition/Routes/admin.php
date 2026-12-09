<?php

declare(strict_types=1);

use App\Modules\Nutrition\Http\Controllers\Admin\ImportController;
use App\Modules\Nutrition\Http\Controllers\Admin\MenuItemController;
use App\Modules\Nutrition\Http\Controllers\Admin\MenuSectionController;
use App\Modules\Nutrition\Http\Controllers\Admin\NutritionController;
use App\Modules\Nutrition\Http\Controllers\Admin\ProductController;
use Illuminate\Support\Facades\Route;

// /api/v1/admin/... — docs/api/nutrition.md §4. Permissions menus.manage / menus.import / nutrition.verify.

Route::middleware('dashboard')->name('nutrition.')->group(function (): void {
    Route::get('outlets/{outlet}/menu-sections', [MenuSectionController::class, 'index'])->name('menu-sections.index');
    Route::post('outlets/{outlet}/menu-sections', [MenuSectionController::class, 'store'])->name('menu-sections.store');
    Route::put('outlets/{outlet}/menu-sections/order', [MenuSectionController::class, 'order'])->name('menu-sections.order');
    Route::patch('menu-sections/{id}', [MenuSectionController::class, 'update'])->name('menu-sections.update');
    Route::delete('menu-sections/{id}', [MenuSectionController::class, 'destroy'])->name('menu-sections.destroy');

    Route::get('outlets/{outlet}/menu-items', [MenuItemController::class, 'index'])->name('menu-items.index');
    Route::post('outlets/{outlet}/menu-items', [MenuItemController::class, 'store'])->name('menu-items.store');
    Route::get('menu-items/{id}', [MenuItemController::class, 'show'])->name('menu-items.show');
    Route::patch('menu-items/{id}', [MenuItemController::class, 'update'])->name('menu-items.update');
    Route::delete('menu-items/{id}', [MenuItemController::class, 'destroy'])->name('menu-items.destroy');
    Route::post('menu-items/{id}/restore', [MenuItemController::class, 'restore'])->name('menu-items.restore');
    Route::post('menu-items/{id}/photo', [MenuItemController::class, 'storePhoto'])->name('menu-items.photo.store');
    Route::delete('menu-items/{id}/photo', [MenuItemController::class, 'destroyPhoto'])->name('menu-items.photo.destroy');
    Route::post('menu-items/{id}/nutrition', [NutritionController::class, 'submit'])->name('menu-items.nutrition');

    Route::get('products', [ProductController::class, 'index'])->name('products.index');
    Route::post('products', [ProductController::class, 'store'])->name('products.store');
    Route::get('products/{id}', [ProductController::class, 'show'])->name('products.show');
    Route::patch('products/{id}', [ProductController::class, 'update'])->name('products.update');
    Route::delete('products/{id}', [ProductController::class, 'destroy'])->name('products.destroy');
    Route::post('products/{id}/nutrition', [NutritionController::class, 'submit'])->name('products.nutrition');

    Route::get('nutrition/queue', [NutritionController::class, 'queue'])->name('queue');
    Route::post('nutrition/submissions/{id}/verify', [NutritionController::class, 'verify'])->name('submissions.verify');
    Route::post('nutrition/submissions/{id}/reject', [NutritionController::class, 'reject'])->name('submissions.reject');
    Route::get('nutrition/submissions/{id}/evidence', [NutritionController::class, 'evidence'])->name('submissions.evidence');
    Route::get('nutrition/subjects/{type}/{id}/history', [NutritionController::class, 'history'])
        ->whereIn('type', ['menu_item', 'product'])->name('history');

    Route::get('menu-imports/template', [ImportController::class, 'template'])->name('imports.template');
    Route::post('outlets/{outlet}/menu-imports', [ImportController::class, 'store'])->name('imports.store');
    Route::get('menu-imports/{id}', [ImportController::class, 'show'])->whereUlid('id')->name('imports.show');
});
