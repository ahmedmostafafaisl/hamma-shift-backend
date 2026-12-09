<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers\Admin;

use App\Modules\Identity\Actions\ConfirmTwoFactor;
use App\Modules\Identity\Actions\EnrollTwoFactor;
use App\Modules\Identity\Actions\PassTwoFactorChallenge;
use App\Modules\Identity\Http\Requests\TwoFactorCodeRequest;
use App\Modules\Identity\Http\Resources\StaffResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class TwoFactorController
{
    public function enroll(Request $request, EnrollTwoFactor $action): JsonResponse
    {
        return response()->json(['data' => $action->execute($request)]);
    }

    public function confirm(TwoFactorCodeRequest $request, ConfirmTwoFactor $action): JsonResponse
    {
        return response()->json(['data' => ['recovery_codes' => $action->execute((string) $request->string('code'), $request)]]);
    }

    public function challenge(TwoFactorCodeRequest $request, PassTwoFactorChallenge $action): StaffResource
    {
        return new StaffResource($action->execute(
            $request->filled('code') ? (string) $request->string('code') : null,
            $request->filled('recovery_code') ? (string) $request->string('recovery_code') : null,
            $request,
        ));
    }
}
