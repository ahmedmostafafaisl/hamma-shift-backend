<?php

declare(strict_types=1);

namespace App\Modules\Diary\Http\Controllers\App;

use App\Modules\Diary\Enums\Meal;
use App\Modules\Diary\Http\Requests\DiaryListRequest;
use App\Modules\Diary\Http\Resources\DiaryEntryResource;
use App\Modules\Diary\Http\Resources\WaterEntryResource;
use App\Modules\Diary\Models\DiaryEntry;
use App\Modules\Diary\Models\DiarySetting;
use App\Modules\Diary\Queries\DiaryQuery;
use App\Modules\Diary\Services\CalorieBudget;
use App\Modules\Diary\Services\DiaryView;
use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Day views with totals and the budget (docs/api/diary.md §4). Sent with no-store. */
final class DiaryDayController
{
    public function show(Request $request, string $date, DiaryQuery $query, CalorieBudget $budgets): JsonResponse
    {
        $user = self::user($request);
        $entries = $query->entriesOn($user->id, $date);
        $water = $query->waterOn($user->id, $date);
        $settings = DiarySetting::query()->find($user->id);
        $budget = $budgets->forUser($user->id, $settings);
        $totals = self::totals($entries->all());

        $meals = [];

        foreach (Meal::cases() as $meal) {
            $inMeal = $entries->filter(fn (DiaryEntry $e): bool => $e->meal === $meal)->values();

            if ($inMeal->isNotEmpty()) {
                $meals[] = [
                    'meal' => $meal->value,
                    'label' => $meal->label(),
                    'energy_kcal' => self::totals($inMeal->all())['energy_kcal'] ?? 0,
                    'entries' => DiaryEntryResource::collection($inMeal)->resolve($request),
                ];
            }
        }

        return response()->json(['data' => [
            'date' => $date,
            'budget' => $budget,
            'totals' => $totals,
            'remaining_kcal' => $budget['energy_kcal'] - (int) ($totals['energy_kcal'] ?? 0),
            'meals' => $meals,
            'water' => [
                'total_ml' => (int) $water->sum('amount_ml'),
                'target_ml' => CalorieBudget::waterTarget($settings),
                'entries' => WaterEntryResource::collection($water)->resolve($request),
            ],
        ]]);
    }

    /** One row per day for charts; days without entries are included with zero totals. */
    public function index(DiaryListRequest $request, DiaryQuery $query, CalorieBudget $budgets): JsonResponse
    {
        $user = self::user($request);
        $from = CarbonImmutable::parse((string) $request->input('from'));
        $to = CarbonImmutable::parse((string) $request->input('to'));
        $settings = DiarySetting::query()->find($user->id);
        $budget = $budgets->forUser($user->id, $settings);
        $sums = $query->dailyTotals($user->id, $from->toDateString(), $to->toDateString());

        $days = [];

        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            $row = $sums[$day->toDateString()] ?? [];
            $totals = [];

            foreach (DiaryEntry::NUTRIENTS as $field) {
                $totals[$field] = DiaryView::round($field, $row[$field] ?? null);
            }

            $totals['energy_kcal'] ??= 0;
            $days[] = [
                'date' => $day->toDateString(),
                'entries' => (int) ($row['entries'] ?? 0),
                'totals' => $totals,
                'water_ml' => (int) ($row['water_ml'] ?? 0),
            ];
        }

        return response()->json(['data' => $days, 'meta' => ['budget' => $budget, 'water_target_ml' => CalorieBudget::waterTarget($settings)]]);
    }

    /**
     * Sums of known values; a nutrient no entry has stays null. Energy is always a number.
     *
     * @param  array<int, DiaryEntry>  $entries
     * @return array<string, int|float|null>
     */
    private static function totals(array $entries): array
    {
        $totals = [];

        foreach (DiaryEntry::NUTRIENTS as $field) {
            $known = array_filter(array_map(fn (DiaryEntry $e): mixed => $e->getAttribute($field), $entries), 'is_numeric');
            $totals[$field] = $known === [] ? null : array_sum(array_map('floatval', $known));
        }

        $totals['energy_kcal'] ??= 0;

        return DiaryView::rounded($totals);
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
