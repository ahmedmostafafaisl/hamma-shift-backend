<?php

declare(strict_types=1);

use App\Modules\Identity\Enums\ConsentPurpose;
use App\Modules\Identity\Http\Controllers\App\AccountController;
use App\Modules\Identity\Http\Controllers\App\ConfirmController;
use App\Modules\Identity\Http\Controllers\App\ConsentController;
use App\Modules\Identity\Http\Controllers\App\ContactController;
use App\Modules\Identity\Http\Controllers\App\DeviceController;
use App\Modules\Identity\Http\Controllers\App\EmailAuthController;
use App\Modules\Identity\Http\Controllers\App\MeController;
use App\Modules\Identity\Http\Controllers\App\OtpLoginController;
use App\Modules\Identity\Http\Controllers\App\PasswordController;
use App\Modules\Identity\Http\Controllers\App\PasswordResetController;
use App\Modules\Identity\Http\Controllers\App\SessionController;
use Illuminate\Support\Facades\Route;

// /api/v1/app/... — docs/api/identity.md §3. OTP and password limits are enforced in the actions.

Route::prefix('auth')->name('identity.auth.')->group(function (): void {
    Route::post('otp/request', [OtpLoginController::class, 'request'])->name('otp.request');
    Route::post('otp/verify', [OtpLoginController::class, 'verify'])->name('otp.verify');

    Route::post('register', [EmailAuthController::class, 'register'])->name('register');
    Route::post('email/verify', [EmailAuthController::class, 'verify'])->name('email.verify');
    Route::post('email/resend', [EmailAuthController::class, 'resend'])->name('email.resend');
    Route::post('login', [EmailAuthController::class, 'login'])->name('login');

    Route::post('password/forgot', [PasswordResetController::class, 'forgot'])->name('password.forgot');
    Route::post('password/reset', [PasswordResetController::class, 'reset'])->name('password.reset');

    Route::post('deletion/cancel', [AccountController::class, 'cancelDeletion'])->name('deletion.cancel');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('logout', [SessionController::class, 'logout'])->name('logout');
        Route::post('logout-all', [SessionController::class, 'logoutAll'])->name('logout-all');
    });
});

Route::middleware('auth:sanctum')->prefix('me')->name('identity.me.')->group(function (): void {
    Route::get('/', [MeController::class, 'show'])->name('show');

    // docs/api/account-deletion.md
    Route::post('deletion', [AccountController::class, 'requestDeletion'])->name('deletion');
    Route::middleware('no-store')->group(function (): void {
        Route::post('exports', [AccountController::class, 'requestExport'])->name('exports.store');
        Route::get('exports', [AccountController::class, 'exports'])->name('exports.index');
        Route::get('exports/{id}/download', [AccountController::class, 'download'])->middleware('signed')->name('exports.download');
    });

    Route::patch('/', [MeController::class, 'update'])->name('update');
    Route::get('devices', [DeviceController::class, 'index'])->name('devices.index');
    Route::put('devices/current/push-token', [DeviceController::class, 'pushToken'])->name('devices.push-token');
    Route::delete('devices/{device}', [DeviceController::class, 'destroy'])->name('devices.destroy');

    // Step 3.3b: recent authentication (D3), contact changes and password (ADR-003).
    Route::post('confirm', [ConfirmController::class, 'confirm'])->name('confirm');
    Route::post('confirm/otp', [ConfirmController::class, 'requestOtp'])->name('confirm.otp');

    foreach (['phone', 'email'] as $contact) {
        Route::post($contact, [ContactController::class, 'request'])->defaults('contact', $contact)->name("{$contact}.request");
        Route::post("{$contact}/verify", [ContactController::class, 'verify'])->defaults('contact', $contact)->name("{$contact}.verify");
        Route::delete($contact, [ContactController::class, 'destroy'])->defaults('contact', $contact)->name("{$contact}.destroy");
    }

    Route::put('password', [PasswordController::class, 'update'])->name('password.update');

    // Step 3.4: health consents (ADR-007). Terms acceptance is not managed here.
    Route::prefix('consents')->name('consents.')->group(function (): void {
        $purposes = implode('|', array_map(fn (ConsentPurpose $p): string => $p->value, ConsentPurpose::managed()));

        Route::get('/', [ConsentController::class, 'index'])->name('index');
        Route::put('{purpose}', [ConsentController::class, 'grant'])->where('purpose', $purposes)->name('grant');
        Route::delete('{purpose}', [ConsentController::class, 'withdraw'])->where('purpose', $purposes)->name('withdraw');
    });
});
