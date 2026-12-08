<?php

declare(strict_types=1);

use App\Modules\Identity\Http\Controllers\Admin\AuthController;
use App\Modules\Identity\Http\Controllers\Admin\MeController;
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
});
