<?php

declare(strict_types=1);

namespace App\Modules\Geography\Http\Requests;

use App\Modules\Geography\Enums\PointOfInterestType;
use App\Shared\Geo\GeoPoint;
use App\Shared\Geo\RadiusSearch;
use App\Shared\Pagination\KeysetCursor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** App filters: GET /cities/{city}/points-of-interest and GET /locate. Guests allowed. */
final class NearbyRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        if ($this->routeIs('*.locate')) {
            return [
                'lat' => ['required', 'numeric', 'between:-90,90'],
                'lng' => ['required', 'numeric', 'between:-180,180'],
            ];
        }

        // ADR-005: filter[...], lat/lng/radius, cursor pagination.
        return [
            'filter' => ['sometimes', 'array:type'],
            'filter.type' => ['sometimes', Rule::enum(PointOfInterestType::class)],
            'lat' => ['required_with:lng', 'numeric', 'between:-90,90'],
            'lng' => ['required_with:lat', 'numeric', 'between:-180,180'],
            'radius' => ['sometimes', 'integer', 'between:1,'.RadiusSearch::MAX_RADIUS_M],
            'cursor' => ['sometimes', 'string', 'max:300'],
            'per_page' => ['sometimes', 'integer', 'between:1,'.KeysetCursor::MAX_PER_PAGE],
        ];
    }

    public function point(): ?GeoPoint
    {
        if ($this->filled('lat') && $this->filled('lng')) {
            return new GeoPoint((float) $this->input('lat'), (float) $this->input('lng'));
        }

        return null;
    }
}
