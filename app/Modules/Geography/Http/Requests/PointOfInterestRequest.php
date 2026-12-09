<?php

declare(strict_types=1);

namespace App\Modules\Geography\Http\Requests;

use App\Modules\Geography\Enums\PointOfInterestType;
use App\Modules\Geography\Models\City;
use App\Modules\Geography\Models\PointOfInterest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class PointOfInterestRequest extends GeographyRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->creating() ? 'create' : 'update', PointOfInterest::class) === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $required = $this->creating() ? 'required' : 'sometimes';

        return [
            'city_id' => [$required, 'string', Rule::exists('cities', 'id')->whereNull('deleted_at')],
            'type' => [$required, Rule::enum(PointOfInterestType::class)],
            'is_active' => ['sometimes', 'boolean'],
        ] + $this->translatable('name', true, 150)
            + $this->translatable('description', false, 2000)
            + $this->pointRules('location', true);
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $cityId = $this->input('city_id');
            if (! is_string($cityId)) {
                $poiId = $this->route('point');
                $cityId = is_string($poiId) ? PointOfInterest::withTrashed()->whereKey($poiId)->value('city_id') : null;
            }

            $this->checkPoint($validator, 'location', is_string($cityId) ? City::query()->find($cityId) : null);
        }];
    }
}
