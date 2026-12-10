<?php

declare(strict_types=1);

namespace App\Modules\Diary\Http\Resources;

use App\Modules\Diary\Models\DiaryEntry;
use App\Modules\Diary\Services\DiaryView;
use App\Shared\Localization\TranslatedText;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A diary entry for its owner. Never contains health data (safe to store for idempotency). @mixin DiaryEntry */
final class DiaryEntryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var DiaryEntry $entry */
        $entry = $this->resource;
        $values = [];

        foreach (DiaryEntry::NUTRIENTS as $field) {
            $values[$field] = DiaryView::round($field, $entry->getAttribute($field));
        }

        return [
            'id' => $entry->id,
            'kind' => $entry->kind->value,
            'menu_item_id' => $entry->subject_type === 'menu_item' ? $entry->subject_id : null,
            'product_id' => $entry->subject_type === 'product' ? $entry->subject_id : null,
            'name' => TranslatedText::of($entry, 'name'),
            'meal' => $entry->meal->value,
            'consumed_at' => $entry->consumed_at->toIso8601ZuluString(),
            'date' => $entry->diary_date->toDateString(),
            'servings' => $entry->servings === null ? null : (float) $entry->servings,
            'amount' => $entry->amount === null ? null : (float) $entry->amount,
            'amount_unit' => $entry->amount_unit,
            ...$values,
            'allergens' => $entry->allergens,
            'source' => $entry->source,
            'source_label' => self::sourceLabel($entry->source),
        ];
    }

    private static function sourceLabel(string $source): string
    {
        $key = $source === 'user' ? 'diary::catalog.sources.user' : 'nutrition::catalog.sources.'.$source;
        $label = __($key);

        return is_string($label) ? $label : $source;
    }
}
