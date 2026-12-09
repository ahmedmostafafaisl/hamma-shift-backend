<?php

declare(strict_types=1);

use App\Modules\Outlets\Http\Controllers\Admin\BadgeController;
use App\Modules\Outlets\Http\Controllers\Admin\BranchController;
use App\Modules\Outlets\Http\Controllers\Admin\MediaController;
use App\Modules\Outlets\Http\Controllers\Admin\OutletController;
use App\Modules\Outlets\Models\Outlet;
use Illuminate\Support\Facades\Route;

// /api/v1/admin/... — docs/api/outlets.md §5. Permissions outlets.manage / outlets.badges (policies).

Route::middleware('dashboard')->name('outlets.')->group(function (): void {
    Route::get('outlets', [OutletController::class, 'index'])->name('index');
    Route::post('outlets', [OutletController::class, 'store'])->name('store');
    Route::get('outlets/{id}', [OutletController::class, 'show'])->name('show');
    Route::patch('outlets/{id}', [OutletController::class, 'update'])->name('update');
    Route::delete('outlets/{id}', [OutletController::class, 'destroy'])->name('destroy');
    Route::post('outlets/{id}/restore', [OutletController::class, 'restore'])->name('restore');
    Route::post('outlets/{id}/publish', [OutletController::class, 'changeStatus'])->name('publish');
    Route::post('outlets/{id}/suspend', [OutletController::class, 'changeStatus'])->name('suspend');
    Route::post('outlets/{id}/unpublish', [OutletController::class, 'changeStatus'])->name('unpublish');

    Route::post('outlets/{outlet}/branches', [BranchController::class, 'store'])->name('branches.store');
    Route::patch('branches/{branch}', [BranchController::class, 'update'])->name('branches.update');
    Route::delete('branches/{id}', [BranchController::class, 'destroy'])->name('branches.destroy');
    Route::post('branches/{id}/restore', [BranchController::class, 'restore'])->name('branches.restore');
    Route::put('branches/{id}/hours', [BranchController::class, 'hours'])->name('branches.hours.update');
    Route::post('branches/{id}/hour-exceptions', [BranchController::class, 'storeException'])->name('branches.exceptions.store');
    Route::patch('hour-exceptions/{id}', [BranchController::class, 'updateException'])->whereNumber('id')->name('exceptions.update');
    Route::delete('hour-exceptions/{id}', [BranchController::class, 'destroyException'])->whereNumber('id')->name('exceptions.destroy');

    Route::put('outlets/{outlet}/media/gallery/order', [MediaController::class, 'order'])->name('media.order');
    Route::post('outlets/{outlet}/media/{collection}', [MediaController::class, 'store'])
        ->whereIn('collection', Outlet::COLLECTIONS)->name('media.store');
    Route::delete('outlets/{outlet}/media/{media}', [MediaController::class, 'destroy'])->whereNumber('media')->name('media.destroy');

    Route::put('outlets/{outlet}/badges/{badge}', [BadgeController::class, 'grant'])->whereIn('badge', ['healthy_choice'])->name('badges.grant');
    Route::delete('outlets/{outlet}/badges/{badge}', [BadgeController::class, 'revoke'])->whereIn('badge', ['healthy_choice'])->name('badges.revoke');
});
