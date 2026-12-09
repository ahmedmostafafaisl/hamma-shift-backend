<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Http\Controllers\App;

use App\Modules\HealthProfile\Actions\DeleteHealthProfile;
use App\Modules\HealthProfile\Actions\SaveHealthProfile;
use App\Modules\HealthProfile\Http\Requests\UpdateHealthProfileRequest;
use App\Modules\HealthProfile\Http\Resources\HealthProfileResource;
use App\Modules\HealthProfile\Models\HealthProfile;
use App\Modules\Identity\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** /me/health-profile: always the signed-in user's own row (no ID in the URL). */
final class HealthProfileController
{
    public function show(Request $request): HealthProfileResource
    {
        $user = self::user($request);

        return new HealthProfileResource(['user' => $user, 'profile' => HealthProfile::query()->find($user->id)]);
    }

    public function update(UpdateHealthProfileRequest $request, SaveHealthProfile $action): HealthProfileResource
    {
        $user = self::user($request);

        return new HealthProfileResource(['user' => $user, 'profile' => $action->execute($user, $request->validated())]);
    }

    public function destroy(Request $request, DeleteHealthProfile $action): Response
    {
        $action->execute(self::user($request));

        return response()->noContent();
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
