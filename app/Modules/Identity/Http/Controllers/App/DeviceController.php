<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers\App;

use App\Modules\Identity\Actions\RevokeDevice;
use App\Modules\Identity\Actions\SetPushToken;
use App\Modules\Identity\Http\Requests\PushTokenRequest;
use App\Modules\Identity\Http\Resources\DeviceResource;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserDevice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\PersonalAccessToken;

final class DeviceController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return DeviceResource::collection($this->user($request)->devices()->latest('last_used_at')->get());
    }

    /** ADR-004: the policy decides; another user's device is a plain 404 (design §3). */
    public function destroy(Request $request, string $device, RevokeDevice $action): Response
    {
        $model = UserDevice::query()->findOrFail($device);
        Gate::forUser($this->user($request))->authorize('delete', $model);

        $action->execute($model);

        return response()->noContent();
    }

    /** Decision NT11: only a phone signed in with a device token has a push token. */
    public function pushToken(PushTokenRequest $request, SetPushToken $action): Response
    {
        // A TransientToken for website sessions, despite the declared type.
        /** @var mixed $token */
        $token = $this->user($request)->currentAccessToken();
        $device = $token instanceof PersonalAccessToken
            ? UserDevice::query()->where('token_id', $token->getKey())->first()
            : null;

        abort_if($device === null, 404);

        $value = $request->input('push_token');
        $action->execute($device, is_string($value) ? $value : null);

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
