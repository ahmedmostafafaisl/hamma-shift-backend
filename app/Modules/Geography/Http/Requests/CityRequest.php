<?php

declare(strict_types=1);

namespace App\Modules\Geography\Http\Requests;

use App\Modules\Geography\Models\City;
use App\Modules\Geography\Services\GeometryValidator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class CityRequest extends GeographyRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->creating() ? 'create' : 'update', City::class) === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $ignore = $this->route('city');

        return [
            'slug' => [$this->creating() ? 'required' : 'sometimes', 'string', 'max:60', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/',
                Rule::unique('cities', 'slug')->ignore(is_string($ignore) ? $ignore : null)],
            'country_code' => ['sometimes', 'string', 'size:2', 'regex:/^[A-Z]{2}$/'],
            'timezone' => ['sometimes', 'string', 'timezone:all'],
            'boundary' => ['sometimes', 'nullable', 'array'],
            'is_active' => ['sometimes', 'boolean'],
            'position' => ['sometimes', 'integer', 'between:0,65535'],
        ] + $this->translatable('name', true, 120) + $this->pointRules('center', true);
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $this->checkPoint($validator, 'center', null);

            if ($this->filled('boundary')) {
                $geometry = app(GeometryValidator::class);
                $polygon = $geometry->parsePolygon($this->input('boundary'));
                $error = $polygon === null ? 'geometry_invalid' : $geometry->checkShape($polygon, null);

                $error === null
                    ? $this->prepared['boundary'] = $polygon
                    : $validator->errors()->add('boundary', self::message($error));
            }
        }];
    }
}
