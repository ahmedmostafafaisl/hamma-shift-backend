<?php

declare(strict_types=1);

namespace App\Modules\Geography\Http\Requests;

use App\Modules\Geography\Enums\PointOfInterestType;
use App\Shared\Geo\GeoPoint;
use App\Shared\Geo\RadiusSearch;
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

        return [
            'type' => ['sometimes', Rule::enum(PointOfInterestType::class)],
            'near' => ['sometimes', 'string', 'regex:/^-?\d{1,2}(\.\d+)?,-?\d{1,3}(\.\d+)?$/'],
            'radius' => ['sometimes', 'integer', 'between:1,'.RadiusSearch::MAX_RADIUS_M],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }

    public function point(): ?GeoPoint
    {
        if ($this->filled('lat') && $this->filled('lng')) {
            return new GeoPoint((float) $this->input('lat'), (float) $this->input('lng'));
        }

        if (! $this->filled('near')) {
            return null;
        }

        [$lat, $lng] = array_map('floatval', explode(',', (string) $this->input('near')));

        return ($lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180) ? new GeoPoint($lat, $lng) : null;
    }
}
