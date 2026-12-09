<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Http\Resources;

use App\Modules\Nutrition\Models\MenuItem;
use App\Modules\Nutrition\Services\MenuPhoto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A menu item for the dashboard: both languages, current verified and latest pending values. @mixin MenuItem */
final class AdminMenuItemResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var MenuItem $item */
        $item = $this->resource;

        return [
            'id' => $item->id,
            'outlet_id' => $item->outlet_id,
            'section_id' => $item->section_id,
            'external_ref' => $item->external_ref,
            'name' => $item->getTranslations('name'),
            'description' => $item->getTranslations('description') ?: null,
            'is_available' => $item->is_available,
            'position' => $item->position,
            'photo' => MenuPhoto::of($item),
            'current_nutrition' => $item->currentNutrition === null ? null : new SubmissionResource($item->currentNutrition),
            'pending_nutrition' => $this->whenLoaded('pendingNutrition', fn () => $item->pendingNutrition === null ? null : new SubmissionResource($item->pendingNutrition)),
            'created_at' => $item->created_at?->toIso8601ZuluString(),
            'updated_at' => $item->updated_at?->toIso8601ZuluString(),
            'deleted_at' => $item->deleted_at?->toIso8601ZuluString(),
        ];
    }
}
