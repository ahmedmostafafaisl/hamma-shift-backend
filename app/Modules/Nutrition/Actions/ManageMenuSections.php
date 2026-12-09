<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Nutrition\Models\MenuSection;
use App\Modules\Nutrition\Services\NutritionAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Menu sections of an outlet: create, rename, delete (items keep existing, unsectioned), order. */
final readonly class ManageMenuSections
{
    public function __construct(private NutritionAudit $audit) {}

    /** @param  array<string, mixed>  $attributes */
    public function save(User $actor, string $outletId, ?MenuSection $section, array $attributes): MenuSection
    {
        if ($section === null) {
            $section = new MenuSection(['outlet_id' => $outletId]);
            $section->position = (int) MenuSection::query()->where('outlet_id', $outletId)->max('position') + 1;
        }

        $event = $section->exists ? 'menu_section.updated' : 'menu_section.created';
        $section->fill($attributes)->save();
        $this->audit->record($actor, $section, $event, ['fields' => array_keys($attributes)]);

        return $section->refresh();
    }

    public function delete(User $actor, MenuSection $section): void
    {
        $section->delete();
        $this->audit->record($actor, $section, 'menu_section.deleted');
    }

    /** @param  list<string>  $ids  every section of the outlet, in the new order */
    public function reorder(User $actor, string $outletId, array $ids): void
    {
        $existing = MenuSection::query()->where('outlet_id', $outletId)->pluck('id')->all();
        $sorted = $ids;
        sort($existing);
        sort($sorted);

        if ($existing !== $sorted) {
            throw ValidationException::withMessages(['ids' => __('validation.in', ['attribute' => 'ids'])]);
        }

        DB::transaction(function () use ($ids): void {
            foreach ($ids as $position => $id) {
                MenuSection::query()->whereKey($id)->update(['position' => $position + 1]);
            }
        });

        $first = MenuSection::query()->find($ids[0] ?? null);

        if ($first !== null) {
            $this->audit->record($actor, $first, 'menu_section.reordered', ['outlet_id' => $outletId]);
        }
    }
}
