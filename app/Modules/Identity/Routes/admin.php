<?php

declare(strict_types=1);

use App\Modules\Identity\Http\Controllers\Admin\AuthController;
use App\Modules\Identity\Http\Controllers\Admin\MeController;
use App\Modules\Identity\Http\Controllers\Admin\RoleController;
use App\Modules\Identity\Http\Controllers\Admin\StaffController;
use App\Modules\Identity\Http\Controllers\Admin\TwoFactorController;
use Illuminate\Support\Facades\Route;

// /api/v1/admin/... — docs/api/identity.md §4. Dashboard cookie sessions only; tokens are ignored.

Route::prefix('auth')->name('identity.auth.')->group(function (): void {
    Route::post('login', [AuthController::class, 'login'])->name('login');
    Route::post('two-factor/enroll', [TwoFactorController::class, 'enroll'])->name('two-factor.enroll');
    Route::post('two-factor/confirm', [TwoFactorController::class, 'confirm'])->name('two-factor.confirm');
    Route::post('two-factor/challenge', [TwoFactorController::class, 'challenge'])->name('two-factor.challenge');
    Route::post('logout', [AuthController::class, 'logout'])->middleware('dashboard')->name('logout');
});

Route::middleware('dashboard')->group(function (): void {
    Route::get('me', [MeController::class, 'show'])->name('identity.me.show');

    // Step 3.3c: staff management (docs/steps/step-3.3c.md).
    Route::prefix('staff')->name('identity.staff.')->group(function (): void {
        Route::get('/', [StaffController::class, 'index'])->name('index');
        Route::post('/', [StaffController::class, 'store'])->name('store');
        Route::patch('{staff}', [StaffController::class, 'update'])->name('update');
        Route::delete('{staff}/roles', [StaffController::class, 'removeRoles'])->name('roles.destroy');
        Route::post('{staff}/two-factor/reset', [StaffController::class, 'resetTwoFactor'])->name('two-factor.reset');
    });

    Route::get('roles', [RoleController::class, 'index'])->name('identity.roles.index');
    Route::put('roles/{role}/permissions', [RoleController::class, 'updatePermissions'])->name('identity.roles.permissions.update');
});
