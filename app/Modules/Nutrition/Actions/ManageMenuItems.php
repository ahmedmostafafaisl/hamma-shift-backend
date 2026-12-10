<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Nutrition\Models\MenuItem;
use App\Modules\Nutrition\Models\MenuSection;
use App\Modules\Nutrition\Services\NutritionAudit;
use App\Modules\Nutrition\Services\SearchColumns;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Menu items: create, update, archive (soft delete), restore, photo. Values go through SubmitNutrition. */
final readonly class ManageMenuItems
{
    public function __construct(
        private SearchColumns $search,
        private NutritionAudit $audit,
    ) {}

    /** @param  array<string, mixed>  $attributes */
    public function save(?User $actor, string $outletId, ?MenuItem $item, array $attributes): MenuItem
    {
        $this->assertSectionOfOutlet($attributes['section_id'] ?? null, $outletId);
        $this->assertReferenceFree($attributes['external_ref'] ?? null, $outletId, $item?->id);

        if ($item === null) {
            $item = new MenuItem(['outlet_id' => $outletId]);
            $item->position = (int) MenuItem::withTrashed()->where('outlet_id', $outletId)->max('position') + 1;
        }

        DB::transaction(function () use ($actor, $item, $attributes): void {
            $event = $item->exists ? 'menu_item.updated' : 'menu_item.created';
            $item->fill($attributes)->save();
            $this->search->rebuild($item);
            $this->audit->record($actor, $item, $event, ['fields' => array_keys($attributes)]);
        });

        return $item->refresh();
    }

    public function archive(User $actor, MenuItem $item): void
    {
        $item->delete();
        $this->audit->record($actor, $item, 'menu_item.archived');
    }

    public function restore(User $actor, MenuItem $item): void
    {
        $item->restore();
        $this->audit->record($actor, $item, 'menu_item.restored');
    }

    public function uploadPhoto(User $actor, MenuItem $item, UploadedFile $file): void
    {
        $item->addMedia($file)
            ->usingFileName(bin2hex(random_bytes(16)).'.'.strtolower($file->getClientOriginalExtension() ?: 'jpg'))
            ->toMediaCollection('photo');

        $this->audit->record($actor, $item, 'menu_item.photo_added');
    }

    public function deletePhoto(User $actor, MenuItem $item): void
    {
        $item->clearMediaCollection('photo');
        $this->audit->record($actor, $item, 'menu_item.photo_removed');
    }

    /** `external_ref` is the import key: unique per outlet, archived items included. */
    private function assertReferenceFree(mixed $reference, string $outletId, ?string $itemId): void
    {
        if ($reference === null) {
            return;
        }

        $taken = MenuItem::withTrashed()->where('outlet_id', $outletId)->where('external_ref', $reference)
            ->when($itemId !== null, fn ($q) => $q->whereKeyNot($itemId))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['external_ref' => __('validation.unique', ['attribute' => 'external_ref'])]);
        }
    }

    private function assertSectionOfOutlet(mixed $sectionId, string $outletId): void
    {
        if ($sectionId === null) {
            return;
        }

        if (! MenuSection::query()->whereKey($sectionId)->where('outlet_id', $outletId)->exists()) {
            throw ValidationException::withMessages(['section_id' => __('validation.exists', ['attribute' => 'section_id'])]);
        }
    }
}
