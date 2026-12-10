<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Http\Controllers\Admin;

use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Actions\ManageBroadcasts;
use App\Modules\Notifications\Http\Requests\BroadcastRequest;
use App\Modules\Notifications\Http\Resources\BroadcastResource;
use App\Modules\Notifications\Models\Broadcast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** docs/api/notifications.md §5. */
final class BroadcastController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::forUser(self::user($request))->authorize('send', [Broadcast::class, null]);
        $perPage = max(1, min($request->integer('per_page', 25), 100));

        return BroadcastResource::collection(Broadcast::query()->latest('id')->paginate($perPage));
    }

    public function show(Request $request, string $id): BroadcastResource
    {
        Gate::forUser(self::user($request))->authorize('send', [Broadcast::class, null]);

        return new BroadcastResource(Broadcast::query()->findOrFail($id));
    }

    public function store(BroadcastRequest $request, ManageBroadcasts $action): JsonResponse
    {
        return (new BroadcastResource($action->save(self::user($request), null, $request->validated())))
            ->response()->setStatusCode(201);
    }

    public function update(BroadcastRequest $request, string $id, ManageBroadcasts $action): BroadcastResource
    {
        return new BroadcastResource($action->save(self::user($request), Broadcast::query()->findOrFail($id), $request->validated()));
    }

    public function send(Request $request, string $id, ManageBroadcasts $action): BroadcastResource
    {
        return new BroadcastResource($action->send(self::user($request), self::authorized($request, $id)));
    }

    public function cancel(Request $request, string $id, ManageBroadcasts $action): BroadcastResource
    {
        return new BroadcastResource($action->cancel(self::user($request), self::authorized($request, $id)));
    }

    public function test(Request $request, string $id, ManageBroadcasts $action): Response
    {
        $action->test(self::user($request), self::authorized($request, $id));

        return response()->noContent();
    }

    /** Safety broadcasts need notifications.safety for every action, not only for creating them. */
    private static function authorized(Request $request, string $id): Broadcast
    {
        $broadcast = Broadcast::query()->findOrFail($id);
        Gate::forUser(self::user($request))->authorize('send', [Broadcast::class, $broadcast->category]);

        return $broadcast;
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
