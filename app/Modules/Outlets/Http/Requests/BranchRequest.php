<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Http\Requests;

use App\Modules\Outlets\Enums\BranchStatus;
use App\Modules\Outlets\Models\Branch;
use App\Shared\Contracts\CityLocator;
use App\Shared\Geo\GeoPoint;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Decision O11: the admin picks the city; it must be active and contain the point. */
final class BranchRequest extends AdminOutletRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->creating() ? 'create' : 'update', Branch::class) === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $required = $this->creating() ? 'required' : 'sometimes';

        return [
            'city_id' => [$required, 'string', 'size:26'],
            'location' => [$required, 'array:lat,lng'],
            'location.lat' => ['required_with:location', 'numeric', 'between:-90,90'],
            'location.lng' => ['required_with:location', 'numeric', 'between:-180,180'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20', 'phone:INTERNATIONAL,SA'],
            'is_open_24h' => ['sometimes', 'boolean'],
            'status' => ['sometimes', Rule::enum(BranchStatus::class)],
        ] + $this->translatable('name', false, 150) + $this->translatable('address', true, 300);
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || (! $this->has('city_id') && ! $this->has('location'))) {
                return;
            }

            $locator = app(CityLocator::class);
            $existing = $this->creating() ? null : Branch::query()->find((string) $this->route('branch'));
            $cityId = (string) ($this->input('city_id') ?? $existing?->city_id);

            if (! $locator->isActiveCity($cityId)) {
                $validator->errors()->add('city_id', self::message('city_inactive'));

                return;
            }

            $point = $this->point() ?? ($existing !== null ? GeoPoint::fromPoint($existing->location) : null);

            if ($point !== null && (! $point->isInSaudiArabia() || ! $locator->cityContains($cityId, $point))) {
                $validator->errors()->add('location', self::message('outside_city'));
            }
        }];
    }

    /** @return array<string, mixed> */
    public function modelAttributes(): array
    {
        $data = parent::modelAttributes();

        if (array_key_exists('location', $data)) {
            $data['location'] = $this->point()?->toPoint();
        }

        return $data;
    }

    private function point(): ?GeoPoint
    {
        $location = $this->input('location');

        return is_array($location) && is_numeric($location['lat'] ?? null) && is_numeric($location['lng'] ?? null)
            ? new GeoPoint((float) $location['lat'], (float) $location['lng'])
            : null;
    }

    private static function message(string $key): string
    {
        $text = __('outlets::validation.'.$key);

        return is_string($text) ? $text : $key;
    }
}
