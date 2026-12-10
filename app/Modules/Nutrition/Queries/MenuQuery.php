<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Queries;

use App\Modules\Nutrition\Models\MenuItem;
use App\Modules\Nutrition\Models\MenuSection;
use App\Modules\Outlets\Enums\OutletStatus;
use App\Modules\Outlets\Models\Outlet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;

/** App reads (guests allowed): the menu of a published outlet and a dish detail. */
final class MenuQuery
{
    /**
     * Sections in order, each with its items; items without a section come last under a null section.
     * Filters other than none drop items without verified values (we cannot know their values).
     *
     * @param  array{max_kcal?: int|null, exclude_allergens?: list<string>, verified_only?: bool}  $filters
     * @return list<array{section: MenuSection|null, items: Collection<int, MenuItem>}>
     */
    public function menu(string $outletId, array $filters): array
    {
        $this->assertPublished($outletId);

        $sections = MenuSection::query()->where('outlet_id', $outletId)->orderBy('position')->orderBy('id')->get();
        $items = MenuItem::query()
            ->where('outlet_id', $outletId)
            ->with(['currentNutrition', 'media'])
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->filter(fn (MenuItem $item): bool => self::passes($item, $filters));

        $groups = [];

        foreach ($sections as $section) {
            $groups[] = ['section' => $section, 'items' => $items->where('section_id', $section->id)->values()];
        }

        $sectionIds = $sections->modelKeys();
        $groups[] = ['section' => null, 'items' => $items->filter(fn (MenuItem $i): bool => ! in_array($i->section_id, $sectionIds, true))->values()];

        return array_values(array_filter($groups, fn (array $g): bool => $g['items']->isNotEmpty()));
    }

    public function item(string $id): MenuItem
    {
        return MenuItem::query()
            ->whereKey($id)
            ->whereHas('outlet', fn (Builder $q) => $q->where('status', OutletStatus::Published->value))
            ->with(['currentNutrition', 'media'])
            ->firstOrFail();
    }

    private function assertPublished(string $outletId): void
    {
        if (! Outlet::query()->whereKey($outletId)->where('status', OutletStatus::Published->value)->exists()) {
            throw (new ModelNotFoundException)->setModel(Outlet::class, [$outletId]);
        }
    }

    /** @param  array{max_kcal?: int|null, exclude_allergens?: list<string>, verified_only?: bool}  $filters */
    private static function passes(MenuItem $item, array $filters): bool
    {
        $maxKcal = $filters['max_kcal'] ?? null;
        $exclude = $filters['exclude_allergens'] ?? [];
        $needsValues = $maxKcal !== null || $exclude !== [] || ($filters['verified_only'] ?? false);
        $nutrition = $item->currentNutrition;

        if ($nutrition === null) {
            return ! $needsValues;
        }

        if ($maxKcal !== null && (int) round((float) $nutrition->energy_kcal) > $maxKcal) {
            return false;
        }

        return array_intersect($exclude, [...$nutrition->allergens, ...$nutrition->may_contain]) === [];
    }
}
