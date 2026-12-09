<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Http\Requests;

use App\Modules\Outlets\Enums\OutletCategory;
use App\Shared\Geo\GeoPoint;
use App\Shared\Geo\RadiusSearch;
use App\Shared\Pagination\KeysetCursor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * App lists and pages (guests allowed), ADR-005 conventions:
 * GET /branches (location required), GET /cities/{city}/outlets, GET /outlets/{id} (location optional).
 */
final class AppListRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $map = $this->routeIs('*.branches.index');

        return [
            'lat' => [$map ? 'required' : 'required_with:lng', 'numeric', 'between:-90,90'],
            'lng' => [$map ? 'required' : 'required_with:lat', 'numeric', 'between:-180,180'],
            'radius' => ['sometimes', 'integer', 'between:1,'.RadiusSearch::MAX_RADIUS_M],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'filter' => ['sometimes', 'array:category,healthy,open_now,outlet'],
            'filter.category' => ['sometimes', Rule::enum(OutletCategory::class)],
            'filter.healthy' => ['sometimes', 'boolean'],
            'filter.open_now' => ['sometimes', 'boolean'],
            'filter.outlet' => ['sometimes', 'string', 'size:26'],
            'cursor' => ['sometimes', 'string', 'max:300'],
            'per_page' => ['sometimes', 'integer', 'between:1,'.KeysetCursor::MAX_PER_PAGE],
        ];
    }

    public function point(): ?GeoPoint
    {
        return $this->filled('lat') && $this->filled('lng')
            ? new GeoPoint((float) $this->input('lat'), (float) $this->input('lng'))
            : null;
    }

    /** @return array{category: OutletCategory|null, healthy: bool, open_now: bool, outlet: string|null} */
    public function filters(): array
    {
        $category = $this->input('filter.category');
        $outlet = $this->input('filter.outlet');

        return [
            'category' => is_string($category) ? OutletCategory::from($category) : null,
            'healthy' => $this->boolean('filter.healthy'),
            'open_now' => $this->boolean('filter.open_now'),
            'outlet' => is_string($outlet) ? $outlet : null,
        ];
    }

    public function searchText(): ?string
    {
        $q = $this->input('q');

        return is_string($q) && trim($q) !== '' ? $q : null;
    }
}
