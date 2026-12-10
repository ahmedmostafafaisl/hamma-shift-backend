<?php

declare(strict_types=1);

namespace App\Modules\Diary\Actions;

use App\Modules\Diary\Enums\EntryKind;
use App\Modules\Diary\Events\DiaryEntryLogged;
use App\Modules\Diary\Exceptions\NutritionNotVerifiedException;
use App\Modules\Diary\Models\DiaryEntry;
use App\Modules\Diary\Services\BusinessDay;
use App\Modules\Diary\Services\EntryValues;
use App\Modules\Identity\Models\User;
use App\Modules\Nutrition\Models\MenuItem;
use App\Modules\Nutrition\Models\Product;
use App\Modules\Outlets\Enums\OutletStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** POST /me/diary/entries (docs/api/diary.md §4). Runs inside the idempotency transaction. */
final class LogDiaryEntry
{
    /** @param  array<string, mixed>  $input  validated */
    public function execute(User $user, array $input): DiaryEntry
    {
        $kind = EntryKind::from((string) $input['kind']);
        $consumedAt = isset($input['consumed_at']) ? CarbonImmutable::parse((string) $input['consumed_at'])->utc() : CarbonImmutable::now();

        $attributes = match ($kind) {
            EntryKind::MenuItem => $this->fromSubject($kind, $this->menuItem((string) $input['menu_item_id']), $input),
            EntryKind::Product => $this->fromSubject($kind, $this->product((string) $input['product_id']), $input),
            EntryKind::Manual => [
                'name' => [app()->getLocale() => (string) $input['name']],
                'allergens' => [],
                'source' => 'user',
                ...EntryValues::manual($input, (float) ($input['servings'] ?? 1)),
            ],
        };

        $entry = new DiaryEntry($attributes + [
            'user_id' => $user->id,
            'kind' => $kind,
            'meal' => $input['meal'],
            'consumed_at' => $consumedAt,
            'diary_date' => BusinessDay::of($consumedAt),
        ]);
        $entry->save();

        DiaryEntryLogged::dispatch($entry->id, $user->id);

        return $entry;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function fromSubject(EntryKind $kind, MenuItem|Product $subject, array $input): array
    {
        $submission = $subject->currentNutrition;

        if ($submission === null) {
            throw new NutritionNotVerifiedException;
        }

        /** @var array{servings?: float|int|string|null, amount?: float|int|string|null} $quantity */
        $quantity = array_intersect_key($input, ['servings' => true, 'amount' => true]);

        return [
            'subject_type' => $kind->value,
            'subject_id' => $subject->getKey(),
            'nutrition_submission_id' => $submission->id,
            'name' => $subject->getTranslations('name'),
            'allergens' => $submission->allergens,
            'source' => $submission->source->value,
            ...EntryValues::fromSubmission($submission, $quantity),
        ];
    }

    private function menuItem(string $id): MenuItem
    {
        return MenuItem::query()
            ->whereKey($id)
            ->whereHas('outlet', fn (Builder $q) => $q->where('status', OutletStatus::Published->value))
            ->with('currentNutrition')
            ->firstOrFail();
    }

    private function product(string $id): Product
    {
        return Product::query()->whereKey($id)->where('is_active', true)->with('currentNutrition')->firstOrFail();
    }
}
