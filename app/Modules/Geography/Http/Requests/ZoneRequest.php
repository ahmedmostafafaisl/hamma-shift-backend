<?php

declare(strict_types=1);

namespace App\Modules\Geography\Http\Requests;

use App\Modules\Geography\Enums\ZoneType;
use App\Modules\Geography\Models\City;
use App\Modules\Geography\Models\Zone;
use App\Modules\Geography\Services\GeometryValidator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class ZoneRequest extends GeographyRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->creating() ? 'create' : 'update', Zone::class) === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $required = $this->creating() ? 'required' : 'sometimes';

        return [
            'city_id' => [$required, 'string', Rule::exists('cities', 'id')->whereNull('deleted_at')],
            'type' => [$required, Rule::enum(ZoneType::class)],
            'geometry' => [$required, 'array'],
            'color' => ['sometimes', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'is_geofence' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'position' => ['sometimes', 'integer', 'between:0,65535'],
        ] + $this->translatable('name', true, 150) + $this->translatable('description', false, 2000);
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! $this->has('geometry')) {
                return;
            }

            $geometry = app(GeometryValidator::class);
            $area = $geometry->parseArea($this->input('geometry'));
            $error = $area === null ? 'geometry_invalid' : $geometry->checkShape($area, $this->city());

            $error === null
                ? $this->prepared['geometry'] = $area
                : $validator->errors()->add('geometry', self::message($error));
        }];
    }

    /** The city the zone belongs to after this change. */
    private function city(): ?City
    {
        $cityId = $this->input('city_id');

        if (! is_string($cityId)) {
            $zoneId = $this->route('zone');
            $cityId = is_string($zoneId) ? Zone::withTrashed()->whereKey($zoneId)->value('city_id') : null;
        }

        return is_string($cityId) ? City::query()->find($cityId) : null;
    }

    /** @return array<string, mixed> */
    public function modelAttributes(): array
    {
        $data = parent::modelAttributes();

        if (array_key_exists('geometry', $data)) {
            $data['area'] = $data['geometry'];
            unset($data['geometry']);
        }

        return $data;
    }
}
