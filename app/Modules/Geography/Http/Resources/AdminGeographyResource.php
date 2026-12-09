<?php

declare(strict_types=1);

namespace App\Modules\Geography\Http\Resources;

use App\Modules\Geography\Models\City;
use App\Modules\Geography\Models\PointOfInterest;
use App\Modules\Geography\Models\Zone;
use App\Shared\Geo\GeoPoint;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Dashboard view of a city, zone or point of interest, with every translation (ADR-006).
 *
 * @property City|Zone|PointOfInterest $resource
 */
final class AdminGeographyResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $record = $this->resource;

        $common = [
            'id' => $record->id,
            'name' => $record->getTranslations('name'),
            'is_active' => $record->is_active,
            'created_at' => $record->created_at?->toIso8601ZuluString(),
            'updated_at' => $record->updated_at?->toIso8601ZuluString(),
            'deleted_at' => $record->deleted_at?->toIso8601ZuluString(),
        ];

        return $common + match (true) {
            $record instanceof City => [
                'slug' => $record->slug,
                'country_code' => $record->country_code,
                'timezone' => $record->timezone,
                'position' => $record->position,
                'center' => GeoPoint::fromPoint($record->center)->toArray(),
                'boundary' => $record->boundary?->toArray(),
            ],
            $record instanceof Zone => [
                'city_id' => $record->city_id,
                'type' => $record->type->value,
                'description' => $record->getTranslations('description') ?: null,
                'color' => $record->color,
                'is_geofence' => $record->is_geofence,
                'position' => $record->position,
                'area_m2' => $record->area_m2,
                'geometry' => $record->area->toArray(),
            ],
            default => [
                'city_id' => $record->city_id,
                'type' => $record->type->value,
                'description' => $record->getTranslations('description') ?: null,
                'location' => GeoPoint::fromPoint($record->location)->toArray(),
            ],
        };
    }
}
