<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers\App;

use App\Modules\Identity\Actions\Logout;
use App\Modules\Identity\Actions\LogoutAll;
use App\Modules\Identity\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class SessionController
{
    public function logout(Request $request, Logout $action): Response
    {
        $action->execute($request);

        return response()->noContent();
    }

    public function logoutAll(Request $request, LogoutAll $action): Response
    {
        /** @var User $user */
        $user = $request->user();
        $action->execute($user, $request);

        return response()->noContent();
    }
}
