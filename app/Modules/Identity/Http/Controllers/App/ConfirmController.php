<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers\App;

use App\Modules\Identity\Actions\ConfirmIdentity;
use App\Modules\Identity\Actions\RequestConfirmationOtp;
use App\Modules\Identity\Http\Requests\ConfirmIdentityRequest;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\OtpSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class ConfirmController
{
    public function confirm(ConfirmIdentityRequest $request, ConfirmIdentity $action): Response
    {
        $action->execute(
            self::user($request),
            $request->filled('password') ? (string) $request->string('password') : null,
            $request->filled('code') ? (string) $request->string('code') : null,
            $request,
        );

        return response()->noContent();
    }

    public function requestOtp(Request $request, RequestConfirmationOtp $action, OtpSettings $settings): JsonResponse
    {
        $expiresIn = $action->execute(self::user($request), (string) $request->ip());

        return response()->json(['data' => [
            'expires_in' => $expiresIn,
            'resend_after' => $settings->resendCooldownSeconds(),
        ]], 202);
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
