<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Queries;

use App\Modules\HealthProfile\Enums\ActivityLevel;
use App\Modules\HealthProfile\Enums\Allergen;
use App\Modules\HealthProfile\Enums\Condition;
use App\Modules\HealthProfile\Enums\DietGoal;
use App\Modules\HealthProfile\Enums\Relationship;
use App\Modules\HealthProfile\Enums\Sex;
use BackedEnum;

/** GET /health/catalog: every coded list with labels in the request language (decision H4). */
final class HealthCatalog
{
    /** @return array<string, list<array{code: string, label: string}>> */
    public function all(): array
    {
        return [
            'sexes' => self::list(Sex::cases()),
            'conditions' => self::list(Condition::cases()),
            'allergens' => self::list(Allergen::cases()),
            'diet_goals' => self::list(DietGoal::cases()),
            'activity_levels' => self::list(ActivityLevel::cases()),
            'relationships' => self::list(Relationship::cases()),
        ];
    }

    /**
     * @param  list<Sex|Condition|Allergen|DietGoal|ActivityLevel|Relationship>  $cases
     * @return list<array{code: string, label: string}>
     */
    private static function list(array $cases): array
    {
        return array_map(fn (BackedEnum $case): array => ['code' => (string) $case->value, 'label' => $case->label()], $cases);
    }
}
