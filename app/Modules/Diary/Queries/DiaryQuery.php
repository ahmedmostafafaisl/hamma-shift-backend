<?php

declare(strict_types=1);

namespace App\Modules\Diary\Queries;

use App\Modules\Diary\Models\DiaryEntry;
use App\Modules\Diary\Models\WaterEntry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** The owner's own reads (docs/api/diary.md §4). Every query is scoped to the user. */
final class DiaryQuery
{
    /**
     * History, newest first, keyset on (consumed_at, id).
     *
     * @param  array{t: string, id: string}|null  $after
     * @return Collection<int, DiaryEntry>
     */
    public function history(string $userId, ?string $from, ?string $to, ?array $after, int $limit): Collection
    {
        $query = DiaryEntry::query()
            ->where('user_id', $userId)
            ->when($from !== null, fn ($q) => $q->where('diary_date', '>=', $from))
            ->when($to !== null, fn ($q) => $q->where('diary_date', '<=', $to))
            ->orderByDesc('consumed_at')
            ->orderByDesc('id')
            ->limit($limit + 1);

        if ($after !== null) {
            $time = CarbonImmutable::parse($after['t'])->utc();
            $query->where(fn ($q) => $q->where('consumed_at', '<', $time)
                ->orWhere(fn ($same) => $same->where('consumed_at', $time)->where('id', '<', $after['id'])));
        }

        return $query->get();
    }

    /** @return Collection<int, DiaryEntry> */
    public function entriesOn(string $userId, string $date): Collection
    {
        return DiaryEntry::query()->where('user_id', $userId)->where('diary_date', $date)->orderBy('consumed_at')->orderBy('id')->get();
    }

    /** @return Collection<int, WaterEntry> */
    public function waterOn(string $userId, string $date): Collection
    {
        return WaterEntry::query()->where('user_id', $userId)->where('diary_date', $date)->orderBy('consumed_at')->orderBy('id')->get();
    }

    /**
     * Sums per day (null when no entry of that day has the nutrient).
     *
     * @return array<string, array<string, mixed>> date => sums, including `entries` and `water_ml`
     */
    public function dailyTotals(string $userId, string $from, string $to): array
    {
        $columns = ['diary_date', DB::raw('count(*) as entries, sum(energy_kcal) as energy_kcal, sum(protein_g) as protein_g, '
            .'sum(carbohydrate_g) as carbohydrate_g, sum(sugars_g) as sugars_g, sum(fat_g) as fat_g, '
            .'sum(saturated_fat_g) as saturated_fat_g, sum(fibre_g) as fibre_g, sum(sodium_mg) as sodium_mg')];
        $days = [];

        foreach (DiaryEntry::query()->toBase()->where('user_id', $userId)->whereBetween('diary_date', [$from, $to])->groupBy('diary_date')->get($columns) as $row) {
            $row = (array) $row;
            $days[(string) $row['diary_date']] = $row;
        }

        $water = WaterEntry::query()->toBase()->where('user_id', $userId)->whereBetween('diary_date', [$from, $to])
            ->groupBy('diary_date')->get(['diary_date', DB::raw('sum(amount_ml) as water_ml')]);

        foreach ($water as $row) {
            $row = (array) $row;
            $days[(string) $row['diary_date']] = ($days[(string) $row['diary_date']] ?? []) + ['water_ml' => $row['water_ml']];
        }

        return $days;
    }

    /**
     * Decision D1 "recent items": distinct things logged in the last 30 days, most used first.
     *
     * @return list<array{entry: DiaryEntry, times: int}>
     */
    public function recent(string $userId, int $limit = 20): array
    {
        $entries = DiaryEntry::query()
            ->where('user_id', $userId)
            ->where('consumed_at', '>=', now()->subDays(30))
            ->orderByDesc('consumed_at')
            ->orderByDesc('id')
            ->limit(1000)
            ->get();

        $groups = [];

        foreach ($entries as $entry) {
            $key = $entry->subject_id !== null
                ? $entry->kind->value.':'.$entry->subject_id
                : 'manual:'.mb_strtolower(implode('|', $entry->getTranslations('name')));

            if (! isset($groups[$key])) {
                $groups[$key] = ['entry' => $entry, 'times' => 0];   // newest entry first
            }

            $groups[$key]['times']++;
        }

        $list = array_values($groups);
        usort($list, fn (array $a, array $b): int => $b['times'] <=> $a['times'] ?: $b['entry']->consumed_at <=> $a['entry']->consumed_at);

        return array_slice($list, 0, $limit);
    }
}
