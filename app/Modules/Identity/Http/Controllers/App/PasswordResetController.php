<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers\App;

use App\Modules\Identity\Actions\RequestPasswordReset;
use App\Modules\Identity\Actions\ResetPassword;
use App\Modules\Identity\Http\Requests\ForgotPasswordRequest;
use App\Modules\Identity\Http\Requests\ResetPasswordRequest;
use App\Modules\Identity\Services\OtpSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

final class PasswordResetController
{
    public function forgot(ForgotPasswordRequest $request, RequestPasswordReset $action, OtpSettings $settings): JsonResponse
    {
        $expiresIn = $action->execute(
            $request->filled('email') ? (string) $request->string('email') : null,
            $request->filled('phone') ? (string) $request->string('phone') : null,
            $request->ipAddress(),
            app()->getLocale(),
        );

        return response()->json(['data' => [
            'expires_in' => $expiresIn,
            'resend_after' => $settings->resendCooldownSeconds(),
        ]], 202);
    }

    public function reset(ResetPasswordRequest $request, ResetPassword $action): Response
    {
        $action->execute(
            $request->filled('email') ? (string) $request->string('email') : null,
            $request->filled('phone') ? (string) $request->string('phone') : null,
            (string) $request->string('code'),
            (string) $request->string('password'),
        );

        return response()->noContent();
    }
}
