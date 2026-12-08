<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers\App;

use App\Modules\Identity\Actions\RemoveContact;
use App\Modules\Identity\Actions\RequestContactChange;
use App\Modules\Identity\Actions\VerifyContactChange;
use App\Modules\Identity\Http\Requests\ContactRequest;
use App\Modules\Identity\Http\Resources\UserResource;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\OtpSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** /me/phone and /me/email (the route default `contact` says which). */
final class ContactController
{
    public function request(ContactRequest $request, RequestContactChange $action, OtpSettings $settings): JsonResponse
    {
        $expiresIn = $action->execute(self::user($request), $request->kind(), $request->value(), $request);

        return response()->json(['data' => [
            'expires_in' => $expiresIn,
            'resend_after' => $settings->resendCooldownSeconds(),
        ]], 202);
    }

    public function verify(ContactRequest $request, VerifyContactChange $action): UserResource
    {
        return new UserResource($action->execute(
            self::user($request),
            $request->kind(),
            $request->value(),
            (string) $request->string('code'),
            $request,
        ));
    }

    public function destroy(ContactRequest $request, RemoveContact $action): UserResource
    {
        return new UserResource($action->execute(self::user($request), $request->kind(), $request));
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
