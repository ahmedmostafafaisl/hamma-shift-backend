<?php

declare(strict_types=1);

namespace App\Modules\Diary\Http\Resources;

use App\Modules\Diary\Models\WaterEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WaterEntry */
final class WaterEntryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var WaterEntry $entry */
        $entry = $this->resource;

        return [
            'id' => $entry->id,
            'amount_ml' => $entry->amount_ml,
            'consumed_at' => $entry->consumed_at->toIso8601ZuluString(),
            'date' => $entry->diary_date->toDateString(),
        ];
    }
}
