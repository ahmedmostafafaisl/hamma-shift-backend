<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers\Admin;

use App\Modules\Identity\Actions\Logout;
use App\Modules\Identity\Actions\StartDashboardLogin;
use App\Modules\Identity\Http\Requests\DashboardLoginRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class AuthController
{
    public function login(DashboardLoginRequest $request, StartDashboardLogin $action): JsonResponse
    {
        $next = $action->execute((string) $request->string('email'), (string) $request->string('password'), $request);

        return response()->json(['data' => ['two_factor' => $next]]);
    }

    public function logout(Request $request, Logout $action): Response
    {
        $action->execute($request);

        return response()->noContent();
    }
}
