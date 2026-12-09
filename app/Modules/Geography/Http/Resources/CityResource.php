<?php

declare(strict_types=1);

namespace App\Modules\Geography\Http\Resources;

use App\Modules\Geography\Models\City;
use App\Shared\Geo\GeoPoint;
use App\Shared\Localization\TranslatedText;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin City */
final class CityResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => TranslatedText::of($this->resource, 'name'),
            'country_code' => $this->country_code,
            'center' => GeoPoint::fromPoint($this->center)->toArray(),
            'boundary' => $this->boundary?->toArray(),
        ];
    }
}
