<?php

declare(strict_types=1);

namespace App\Modules\Activity\Http\Controllers\App;

use App\Modules\Activity\Actions\RecordActivity;
use App\Modules\Activity\Enums\ActivitySource;
use App\Modules\Activity\Http\Requests\ActivityRequest;
use App\Modules\Activity\Models\ActivitySetting;
use App\Modules\Activity\Queries\ActivityQuery;
use App\Modules\Activity\Services\ActivityWindow;
use App\Modules\Identity\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/** docs/api/activity.md §3. Owner only. */
final class ActivityController
{
    /** The stored idempotent response holds a count only. */
    public function sync(ActivityRequest $request, RecordActivity $action): JsonResponse
    {
        /** @var list<array<string, mixed>> $days */
        $days = array_values((array) $request->validated('days'));
        $count = $action->record(self::user($request), ActivitySource::from((string) $request->input('source')), $days);

        return response()->json(['data' => ['synced' => $count]]);
    }

    public function updateManual(ActivityRequest $request, string $date, RecordActivity $action, ActivityQuery $query): JsonResponse
    {
        self::assertInWindow($date);
        $user = self::user($request);
        $action->record($user, ActivitySource::Manual, [['date' => $date] + $request->validated()]);

        return response()->json(['data' => $query->days($user->id, $date, $date)[0]]);
    }

    public function destroyManual(Request $request, string $date, RecordActivity $action): Response
    {
        $action->deleteManual(self::user($request), $date);

        return response()->noContent();
    }

    public function show(Request $request, string $date, ActivityQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->days(self::user($request)->id, $date, $date)[0]]);
    }

    public function index(ActivityRequest $request, ActivityQuery $query): JsonResponse
    {
        $user = self::user($request);

        return response()->json([
            'data' => $query->days($user->id, (string) $request->input('from'), (string) $request->input('to')),
            'meta' => ['step_target' => $query->stepTarget($user->id)],
        ]);
    }

    public function destroy(ActivityRequest $request, RecordActivity $action): Response
    {
        $source = $request->input('source');
        $action->deleteAll(self::user($request), is_string($source) ? ActivitySource::from($source) : null);

        return response()->noContent();
    }

    public function settings(Request $request, ActivityQuery $query): JsonResponse
    {
        $user = self::user($request);
        $settings = ActivitySetting::query()->find($user->id);

        return response()->json(['data' => ['step_target' => $settings?->step_target, 'step_target_effective' => $query->stepTarget($user->id)]]);
    }

    public function updateSettings(ActivityRequest $request, RecordActivity $action, ActivityQuery $query): JsonResponse
    {
        $target = $request->input('step_target');
        $action->saveStepTarget(self::user($request), $target === null ? null : (int) $target);

        return $this->settings($request, $query);
    }

    private static function assertInWindow(string $date): void
    {
        if (! ActivityWindow::contains($date)) {
            throw ValidationException::withMessages(['date' => __('activity::errors.date_window', ['days' => ActivityWindow::DAYS_BACK])]);
        }
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
