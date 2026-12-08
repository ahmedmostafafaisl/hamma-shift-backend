<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers\App;

use App\Modules\Identity\Actions\ChangePassword;
use App\Modules\Identity\Http\Requests\ChangePasswordRequest;
use App\Modules\Identity\Models\User;
use Illuminate\Http\Response;

final class PasswordController
{
    public function update(ChangePasswordRequest $request, ChangePassword $action): Response
    {
        /** @var User $user */
        $user = $request->user();
        $action->execute($user, (string) $request->string('password'), $request);

        return response()->noContent();
    }
}
