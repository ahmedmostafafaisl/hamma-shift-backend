<?php

declare(strict_types=1);

namespace App\Modules\Diary\Models;

use App\Modules\Diary\Enums\EntryKind;
use App\Modules\Diary\Enums\Meal;
use App\Shared\Contracts\OwnedByUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Spatie\Translatable\HasTranslations;

/**
 * What a user ate, how much and when, with the values of the amount eaten copied at logging time
 * (docs/api/diary.md §1). Personal data (ADR-007), owner-only.
 *
 * @property string $id
 * @property string $user_id
 * @property EntryKind $kind
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property string|null $nutrition_submission_id
 * @property Meal $meal
 * @property CarbonImmutable $consumed_at
 * @property CarbonImmutable $diary_date
 * @property string|null $servings
 * @property string|null $amount
 * @property string|null $amount_unit
 * @property string $energy_kcal
 * @property string|null $protein_g
 * @property string|null $carbohydrate_g
 * @property string|null $sugars_g
 * @property string|null $fat_g
 * @property string|null $saturated_fat_g
 * @property string|null $fibre_g
 * @property string|null $sodium_mg
 * @property list<string> $allergens
 * @property string $source
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class DiaryEntry extends Model implements OwnedByUser
{
    use HasTranslations;
    use HasUlids;

    public const NUTRIENTS = ['energy_kcal', 'protein_g', 'carbohydrate_g', 'sugars_g', 'fat_g', 'saturated_fat_g', 'fibre_g', 'sodium_mg'];

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $guarded = ['id'];

    public function ownerId(): string
    {
        return $this->user_id;
    }

    protected function casts(): array
    {
        $casts = [
            'kind' => EntryKind::class,
            'meal' => Meal::class,
            'consumed_at' => 'datetime',
            'diary_date' => 'date',
            'servings' => 'decimal:2',
            'amount' => 'decimal:1',
            'allergens' => 'array',
        ];

        foreach (self::NUTRIENTS as $field) {
            $casts[$field] = 'decimal:2';
        }

        return $casts;
    }
}
