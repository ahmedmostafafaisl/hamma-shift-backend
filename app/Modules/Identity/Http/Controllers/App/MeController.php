<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers\App;

use App\Modules\Identity\Actions\UpdateProfile;
use App\Modules\Identity\Http\Requests\UpdateProfileRequest;
use App\Modules\Identity\Http\Resources\UserResource;
use App\Modules\Identity\Models\User;
use Illuminate\Http\Request;

final class MeController
{
    public function show(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function update(UpdateProfileRequest $request, UpdateProfile $action): UserResource
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array{name?: string|null, preferred_locale?: string} $data */
        $data = $request->validated();

        return new UserResource($action->execute($user, $data));
    }
}
