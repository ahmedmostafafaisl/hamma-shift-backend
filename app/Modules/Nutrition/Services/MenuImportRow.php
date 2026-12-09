<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Services;

use App\Modules\Nutrition\Actions\ManageMenuItems;
use App\Modules\Nutrition\Models\MenuItem;
use App\Modules\Nutrition\Models\MenuSection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * One import row (decision N10): validated like the dashboard, upserted by `external_ref`; changed
 * values become a pending submission, unchanged values create nothing. Never auto-verified.
 */
final readonly class MenuImportRow
{
    public function __construct(
        private SubmissionValidator $validator,
        private SubmissionRecorder $recorder,
        private ManageMenuItems $items,
    ) {}

    /**
     * @param  array<string, string|null>  $row
     * @return 'created'|'updated'|'unchanged'
     *
     * @throws ValidationException with keys in template column names
     */
    public function apply(string $outletId, array $row, bool $dryRun): string
    {
        [$item, $values] = $this->validate($row);
        $existing = MenuItem::withTrashed()->where('outlet_id', $outletId)->where('external_ref', $item['external_ref'])->first();

        if ($dryRun) {
            return $existing === null ? 'created' : 'updated';
        }

        return DB::transaction(function () use ($outletId, $item, $values, $existing): string {
            $item['section_id'] = $this->section($outletId, $item['section']);
            unset($item['section']);

            if ($existing?->trashed()) {
                $existing->restore();
            }

            $saved = $this->items->save(null, $outletId, $existing, $item);
            $submission = $this->recorder->submit($saved, $values, null, 'import');

            return match (true) {
                $existing === null => 'created',
                $submission !== null || $existing->wasChanged() => 'updated',
                default => 'unchanged',
            };
        });
    }

    /**
     * @param  array<string, string|null>  $row
     * @return array{0: array<string, mixed>, 1: array<string, mixed>} item attributes and submission values
     */
    private function validate(array $row): array
    {
        $list = fn (?string $codes): array => $codes === null ? [] : array_values(array_filter(array_map('trim', explode('|', strtolower($codes))), fn (string $c): bool => $c !== ''));
        $pair = fn (string $field): ?array => ($row["{$field}_ar"] ?? null) === null && ($row["{$field}_en"] ?? null) === null
            ? null : ['ar' => $row["{$field}_ar"] ?? null, 'en' => $row["{$field}_en"] ?? null];

        $input = [
            'external_ref' => $row['external_ref'] ?? null,
            'name' => $pair('name') ?? [],
            'description' => $pair('description'),
            'section' => $pair('section'),
            'is_available' => $row['is_available'] ?? '1',
            'basis' => $row['basis'] ?? null,
            'serving_size' => $row['serving_size'] ?? null,
            'serving_unit' => $row['serving_unit'] ?? null,
            'serving_label' => $pair('serving_label'),
            'allergens' => $list($row['allergens'] ?? null),
            'may_contain' => $list($row['may_contain'] ?? null),
            'source' => $row['source'] ?? null,
        ];

        foreach (array_keys(NutritionRules::MAXIMA) as $field) {
            $input[$field] = $row[$field] ?? null;
        }

        $itemRules = [
            'external_ref' => ['required', 'string', 'max:64'],
            'name' => ['required', 'array:ar,en'],
            'name.ar' => ['required', 'string', 'max:150'],
            'name.en' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'array:ar,en'],
            'description.ar' => ['required_with:description', 'string', 'max:2000'],
            'description.en' => ['required_with:description', 'string', 'max:2000'],
            'section' => ['nullable', 'array:ar,en'],
            'section.ar' => ['required_with:section', 'string', 'max:100'],
            'section.en' => ['required_with:section', 'string', 'max:100'],
            'is_available' => ['required', Rule::in(['0', '1', 'true', 'false', 'yes', 'no'])],
        ];

        $validator = Validator::make($input, $itemRules + SubmissionValidator::rules());

        if ($validator->fails()) {
            throw ValidationException::withMessages(self::toColumns($validator->errors()->toArray()));
        }

        /** @var array<string, mixed> $data */
        $data = $validator->validated();

        try {
            $this->validator->assertSane($data);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(self::toColumns($e->errors()));
        }

        $item = [
            'external_ref' => $data['external_ref'],
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'section' => $data['section'] ?? null,
            'is_available' => in_array($data['is_available'], ['1', 'true', 'yes'], true),
        ];

        return [$item, array_diff_key($data, array_flip(['external_ref', 'name', 'description', 'section', 'is_available']))];
    }

    /** @param  array{ar: string, en: string}|null  $name */
    private function section(string $outletId, ?array $name): ?string
    {
        if ($name === null) {
            return null;
        }

        $section = MenuSection::query()->where('outlet_id', $outletId)->where('name->en', $name['en'])->first();

        if ($section === null) {
            $section = new MenuSection(['outlet_id' => $outletId, 'name' => $name]);
            $section->position = (int) MenuSection::query()->where('outlet_id', $outletId)->max('position') + 1;
            $section->save();
        }

        return $section->id;
    }

    /**
     * Maps validation keys back to template columns: name.ar → name_ar, allergens.2 → allergens.
     *
     * @param  array<string, array<int, string>|string>  $errors
     * @return array<string, string>
     */
    private static function toColumns(array $errors): array
    {
        $columns = [];

        foreach ($errors as $key => $messages) {
            $column = preg_replace(['/^(name|description|section|serving_label)\.(ar|en)$/', '/\.\d+$/'], ['$1_$2', ''], (string) $key);
            $columns[(string) $column] ??= is_array($messages) ? (string) ($messages[0] ?? '') : $messages;
        }

        return $columns;
    }
}
