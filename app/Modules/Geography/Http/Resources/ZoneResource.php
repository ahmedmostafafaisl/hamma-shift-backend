<?php

declare(strict_types=1);

namespace App\Modules\Geography\Http\Resources;

use App\Modules\Geography\Models\Zone;
use App\Shared\Localization\TranslatedText;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A zone layer for the map; geometry is GeoJSON (longitude first), decision G8.
 *
 * @mixin Zone
 */
final class ZoneResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'city_id' => $this->city_id,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'name' => TranslatedText::of($this->resource, 'name'),
            'description' => TranslatedText::of($this->resource, 'description'),
            'color' => $this->color,
            'is_geofence' => $this->is_geofence,
            'geometry' => $this->when(! $request->routeIs('*.locate'), fn () => $this->area->toArray()),
        ];
    }
}
