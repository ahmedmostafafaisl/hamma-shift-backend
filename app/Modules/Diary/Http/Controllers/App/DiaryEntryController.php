<?php

declare(strict_types=1);

namespace App\Modules\Diary\Http\Controllers\App;

use App\Modules\Diary\Actions\LogDiaryEntry;
use App\Modules\Diary\Actions\UpdateDiaryEntry;
use App\Modules\Diary\Http\Requests\DiaryEntryRequest;
use App\Modules\Diary\Http\Requests\DiaryListRequest;
use App\Modules\Diary\Http\Resources\DiaryEntryResource;
use App\Modules\Diary\Models\DiaryEntry;
use App\Modules\Diary\Queries\DiaryQuery;
use App\Modules\Identity\Models\User;
use App\Shared\Pagination\KeysetCursor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class DiaryEntryController
{
    public function index(DiaryListRequest $request, DiaryQuery $query): JsonResponse
    {
        $perPage = KeysetCursor::perPage($request->input('per_page'));
        $cursor = KeysetCursor::decode($request->string('cursor')->toString() ?: null, ['t', 'id']);
        $from = $request->input('filter.from');
        $to = $request->input('filter.to');

        $rows = $query->history(
            self::user($request)->id,
            is_string($from) ? $from : null,
            is_string($to) ? $to : null,
            $cursor === null ? null : ['t' => (string) $cursor['t'], 'id' => (string) $cursor['id']],
            $perPage,
        );

        $page = $rows->take($perPage);
        $last = $page->last();
        $next = $rows->count() > $perPage && $last !== null
            ? KeysetCursor::encode(['t' => $last->consumed_at->toIso8601ZuluString(), 'id' => $last->id])
            : null;

        return KeysetCursor::response(DiaryEntryResource::collection($page)->resolve($request), $next, $perPage);
    }

    public function store(DiaryEntryRequest $request, LogDiaryEntry $action): JsonResponse
    {
        return (new DiaryEntryResource($action->execute(self::user($request), $request->validated())))
            ->response()->setStatusCode(201);
    }

    public function update(DiaryEntryRequest $request, string $entry, UpdateDiaryEntry $action): DiaryEntryResource
    {
        return new DiaryEntryResource($action->execute(self::owned($request, 'update', $entry), $request->validated()));
    }

    public function destroy(Request $request, string $entry): Response
    {
        self::owned($request, 'delete', $entry)->delete();

        return response()->noContent();
    }

    /** ADR-004: the policy decides; another user's entry is a 404. */
    private static function owned(Request $request, string $ability, string $id): DiaryEntry
    {
        $model = DiaryEntry::query()->findOrFail($id);
        Gate::forUser(self::user($request))->authorize($ability, $model);

        return $model;
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
