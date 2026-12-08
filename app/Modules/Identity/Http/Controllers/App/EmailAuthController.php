<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers\App;

use App\Modules\Identity\Actions\LoginWithPassword;
use App\Modules\Identity\Actions\RegisterWithEmail;
use App\Modules\Identity\Actions\ResendEmailVerification;
use App\Modules\Identity\Actions\VerifyEmail;
use App\Modules\Identity\Http\Requests\EmailRequest;
use App\Modules\Identity\Http\Requests\LoginRequest;
use App\Modules\Identity\Http\Requests\RegisterRequest;
use App\Modules\Identity\Http\Requests\VerifyEmailRequest;
use App\Modules\Identity\Http\Resources\LoginResource;
use App\Modules\Identity\Services\OtpSettings;
use Illuminate\Http\JsonResponse;

final class EmailAuthController
{
    public function register(RegisterRequest $request, RegisterWithEmail $action): JsonResponse
    {
        $expiresIn = $action->execute(
            (string) $request->string('name'),
            (string) $request->string('email'),
            (string) $request->string('password'),
            $request->boolean('terms_accepted'),
            $request->preferredLocale(),
            $request->ipAddress(),
        );

        return response()->json(['data' => ['verification_required' => true, 'expires_in' => $expiresIn]], 202);
    }

    public function verify(VerifyEmailRequest $request, VerifyEmail $action): JsonResponse
    {
        $result = $action->execute((string) $request->string('email'), (string) $request->string('code'), $request->device(), $request);

        return (new LoginResource($result))->response();
    }

    public function resend(EmailRequest $request, ResendEmailVerification $action, OtpSettings $settings): JsonResponse
    {
        $expiresIn = $action->execute((string) $request->string('email'), $request->ipAddress());

        return response()->json(['data' => [
            'expires_in' => $expiresIn,
            'resend_after' => $settings->resendCooldownSeconds(),
        ]], 202);
    }

    public function login(LoginRequest $request, LoginWithPassword $action): JsonResponse
    {
        $result = $action->execute((string) $request->string('email'), (string) $request->string('password'), $request->device(), $request);

        return (new LoginResource($result))->response();
    }
}
