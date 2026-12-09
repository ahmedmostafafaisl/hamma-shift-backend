<?php

declare(strict_types=1);

namespace App\Modules\Geography\Http\Requests;

use App\Modules\Geography\Models\City;
use App\Modules\Geography\Services\GeometryValidator;
use App\Shared\Geo\GeoPoint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Shared rules for dashboard geography input: both languages required (ADR-006), {lat, lng}
 * points, and model attributes ready to save (translations, spatial objects).
 */
abstract class GeographyRequest extends FormRequest
{
    /** @var array<string, mixed> */
    protected array $prepared = [];

    protected function creating(): bool
    {
        return $this->isMethod('POST');
    }

    /** @return array<string, mixed> */
    protected function translatable(string $field, bool $required, int $max): array
    {
        $rule = $required
            ? [$this->creating() ? 'required' : 'sometimes', 'array:ar,en']
            : ['sometimes', 'nullable', 'array:ar,en'];

        return [
            $field => $rule,
            "{$field}.ar" => ["required_with:{$field}", 'string', "max:{$max}"],
            "{$field}.en" => ["required_with:{$field}", 'string', "max:{$max}"],
        ];
    }

    /** @return array<string, mixed> */
    protected function pointRules(string $field, bool $required): array
    {
        return [
            $field => [$required && $this->creating() ? 'required' : 'sometimes', 'array:lat,lng'],
            "{$field}.lat" => ["required_with:{$field}", 'numeric', 'between:-90,90'],
            "{$field}.lng" => ["required_with:{$field}", 'numeric', 'between:-180,180'],
        ];
    }

    protected function point(string $field): ?GeoPoint
    {
        $value = $this->input($field);

        if (! is_array($value) || ! is_numeric($value['lat'] ?? null) || ! is_numeric($value['lng'] ?? null)) {
            return null;
        }

        return new GeoPoint((float) $value['lat'], (float) $value['lng']);
    }

    protected function checkPoint(Validator $validator, string $field, ?City $city): void
    {
        $point = $this->point($field);

        if ($point === null) {
            return;
        }

        $error = app(GeometryValidator::class)->checkPoint($point, $city);

        if ($error !== null) {
            $validator->errors()->add($field, self::message($error));
        } else {
            $this->prepared[$field] = $point->toPoint();
        }
    }

    protected static function message(string $key): string
    {
        $text = __('geography::validation.'.$key, ['max' => GeometryValidator::MAX_POINTS]);

        return is_string($text) ? $text : $key;
    }

    /**
     * Validated input with spatial objects in place, ready for the model.
     *
     * @return array<string, mixed>
     */
    public function modelAttributes(): array
    {
        /** @var array<string, mixed> $data */
        $data = $this->validated();

        foreach ($this->prepared as $key => $value) {
            if (array_key_exists($key, $data)) {
                $data[$key] = $value;
            }
        }

        return $data;
    }
}
