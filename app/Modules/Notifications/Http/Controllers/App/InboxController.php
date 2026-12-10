<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Http\Controllers\App;

use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Actions\ManageInbox;
use App\Modules\Notifications\Http\Requests\InboxRequest;
use App\Modules\Notifications\Http\Requests\PreferencesRequest;
use App\Modules\Notifications\Http\Resources\NotificationResource;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Services\Preferences;
use App\Shared\Pagination\KeysetCursor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** docs/api/notifications.md §4. ULIDs sort by time, so the cursor is the last ID. */
final class InboxController
{
    public function index(InboxRequest $request): JsonResponse
    {
        $perPage = KeysetCursor::perPage($request->input('per_page'));
        $cursor = KeysetCursor::decode($request->string('cursor')->toString() ?: null, ['id']);

        $rows = Notification::query()
            ->where('user_id', self::user($request)->id)
            ->when($request->boolean('filter.unread'), fn ($q) => $q->whereNull('read_at'))
            ->when($cursor !== null, fn ($q) => $q->where('id', '<', (string) ($cursor['id'] ?? '')))
            ->orderByDesc('id')
            ->limit($perPage + 1)
            ->get();

        $page = $rows->take($perPage);
        $last = $page->last();
        $next = $rows->count() > $perPage && $last !== null ? KeysetCursor::encode(['id' => $last->id]) : null;

        return KeysetCursor::response(NotificationResource::collection($page)->resolve($request), $next, $perPage);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        $count = Notification::query()->where('user_id', self::user($request)->id)->whereNull('read_at')->count();

        return response()->json(['data' => ['count' => $count]]);
    }

    public function read(Request $request, string $id, ManageInbox $action): NotificationResource
    {
        return new NotificationResource($action->markRead(self::owned($request, $id)));
    }

    public function readAll(Request $request, ManageInbox $action): Response
    {
        $action->markAllRead(self::user($request));

        return response()->noContent();
    }

    public function destroy(Request $request, string $id, ManageInbox $action): Response
    {
        $action->delete(self::owned($request, $id));

        return response()->noContent();
    }

    public function preferences(Request $request, Preferences $preferences): JsonResponse
    {
        return response()->json(['data' => $preferences->of(self::user($request)->id)]);
    }

    public function updatePreferences(PreferencesRequest $request, ManageInbox $action, Preferences $preferences): JsonResponse
    {
        $user = self::user($request);
        $action->savePreferences($user, $request->boolean('announcements'), $request->boolean('tips'));

        return response()->json(['data' => $preferences->of($user->id)]);
    }

    /** ADR-004: the policy decides; another user's notification is a 404. */
    private static function owned(Request $request, string $id): Notification
    {
        $notification = Notification::query()->findOrFail($id);
        Gate::forUser(self::user($request))->authorize('update', $notification);

        return $notification;
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
