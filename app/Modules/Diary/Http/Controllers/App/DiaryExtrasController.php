<?php

declare(strict_types=1);

namespace App\Modules\Diary\Http\Controllers\App;

use App\Modules\Diary\Actions\ManageWater;
use App\Modules\Diary\Actions\SaveDiarySettings;
use App\Modules\Diary\Http\Requests\DiarySettingsRequest;
use App\Modules\Diary\Http\Requests\WaterRequest;
use App\Modules\Diary\Http\Resources\DiaryEntryResource;
use App\Modules\Diary\Http\Resources\WaterEntryResource;
use App\Modules\Diary\Models\DiarySetting;
use App\Modules\Diary\Models\WaterEntry;
use App\Modules\Diary\Queries\DiaryQuery;
use App\Modules\Diary\Services\CalorieBudget;
use App\Modules\Identity\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Recent items, settings and water (docs/api/diary.md §4). */
final class DiaryExtrasController
{
    public function recent(Request $request, DiaryQuery $query): JsonResponse
    {
        $items = array_map(fn (array $group): array => [
            'times_logged' => $group['times'],
            'last_entry' => (new DiaryEntryResource($group['entry']))->resolve($request),
        ], $query->recent(self::user($request)->id));

        return response()->json(['data' => $items]);
    }

    public function showSettings(Request $request, CalorieBudget $budgets): JsonResponse
    {
        return $this->settings($request, DiarySetting::query()->find(self::user($request)->id), $budgets);
    }

    public function updateSettings(DiarySettingsRequest $request, SaveDiarySettings $action, CalorieBudget $budgets): JsonResponse
    {
        $calories = $request->input('calorie_target');
        $water = $request->input('water_target_ml');
        $settings = $action->execute(self::user($request), $calories === null ? null : (int) $calories, $water === null ? null : (int) $water);

        return $this->settings($request, $settings, $budgets);
    }

    public function storeWater(WaterRequest $request, ManageWater $action): JsonResponse
    {
        $at = $request->input('consumed_at');
        $entry = $action->log(self::user($request), $request->integer('amount_ml'), is_string($at) ? $at : null);

        return (new WaterEntryResource($entry))->response()->setStatusCode(201);
    }

    public function destroyWater(Request $request, string $entry, ManageWater $action): Response
    {
        $model = WaterEntry::query()->findOrFail($entry);
        Gate::forUser(self::user($request))->authorize('delete', $model);
        $action->delete($model);

        return response()->noContent();
    }

    private function settings(Request $request, ?DiarySetting $settings, CalorieBudget $budgets): JsonResponse
    {
        return response()->json(['data' => [
            'calorie_target' => $settings?->calorie_target,
            'water_target_ml' => $settings?->water_target_ml,
            'budget' => $budgets->forUser(self::user($request)->id, $settings),
            'water_target_effective_ml' => CalorieBudget::waterTarget($settings),
        ]]);
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
