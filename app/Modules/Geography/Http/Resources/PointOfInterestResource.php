<?php

declare(strict_types=1);

namespace App\Modules\Geography\Http\Resources;

use App\Modules\Geography\Models\PointOfInterest;
use App\Shared\Geo\GeoPoint;
use App\Shared\Localization\TranslatedText;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PointOfInterest */
final class PointOfInterestResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        // Only present on radius searches (RadiusSearch adds the column).
        $distance = $this->resource->getAttributes()['distance_m'] ?? null;

        return [
            'id' => $this->id,
            'city_id' => $this->city_id,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'name' => TranslatedText::of($this->resource, 'name'),
            'description' => TranslatedText::of($this->resource, 'description'),
            'location' => GeoPoint::fromPoint($this->location)->toArray(),
            'distance_m' => $this->when($distance !== null, fn (): int => (int) $distance),
        ];
    }
}
