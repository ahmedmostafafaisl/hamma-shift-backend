<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers\App;

use App\Modules\Identity\Actions\RequestLoginOtp;
use App\Modules\Identity\Actions\VerifyLoginOtp;
use App\Modules\Identity\Http\Requests\RequestOtpRequest;
use App\Modules\Identity\Http\Requests\VerifyOtpRequest;
use App\Modules\Identity\Http\Resources\LoginResource;
use App\Modules\Identity\Services\OtpSettings;
use Illuminate\Http\JsonResponse;

final class OtpLoginController
{
    public function request(RequestOtpRequest $request, RequestLoginOtp $action, OtpSettings $settings): JsonResponse
    {
        $expiresIn = $action->execute((string) $request->string('phone'), $request->ipAddress(), $request->preferredLocale());

        return response()->json(['data' => [
            'expires_in' => $expiresIn,
            'resend_after' => $settings->resendCooldownSeconds(),
        ]], 202);
    }

    public function verify(VerifyOtpRequest $request, VerifyLoginOtp $action): JsonResponse
    {
        $result = $action->execute(
            (string) $request->string('phone'),
            (string) $request->string('code'),
            $request->device(),
            $request->boolean('terms_accepted'),
            $request->preferredLocale(),
            $request,
        );

        return (new LoginResource($result))->response();
    }
}
