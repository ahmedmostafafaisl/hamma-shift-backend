<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Models;

use App\Modules\Nutrition\Enums\NutritionBasis;
use App\Modules\Nutrition\Enums\NutritionSource;
use App\Modules\Nutrition\Enums\ServingUnit;
use App\Modules\Nutrition\Enums\SubmissionStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Translatable\HasTranslations;

/**
 * One set of nutrition values with its source and review status (ADR-002). Append-only: values
 * never change after creation; only the review fields do.
 *
 * @property string $id
 * @property string $subject_type
 * @property string $subject_id
 * @property NutritionBasis $basis
 * @property string|null $serving_size
 * @property ServingUnit|null $serving_unit
 * @property string $energy_kcal
 * @property string|null $protein_g
 * @property string|null $carbohydrate_g
 * @property string|null $sugars_g
 * @property string|null $fat_g
 * @property string|null $saturated_fat_g
 * @property string|null $fibre_g
 * @property string|null $sodium_mg
 * @property list<string> $allergens
 * @property list<string> $may_contain
 * @property NutritionSource $source
 * @property string|null $evidence_note
 * @property string|null $override_reason
 * @property SubmissionStatus $status
 * @property string|null $submitted_by
 * @property string $submitted_via
 * @property string|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property string|null $rejection_reason
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class NutritionSubmission extends Model implements HasMedia
{
    use HasTranslations;
    use HasUlids;
    use InteractsWithMedia;

    /** Nutrient columns in display order. */
    public const NUTRIENTS = ['energy_kcal', 'protein_g', 'carbohydrate_g', 'sugars_g', 'fat_g', 'saturated_fat_g', 'fibre_g', 'sodium_mg'];

    /** Fields that make two submissions different (used to skip unchanged re-imports). */
    public const VALUE_FIELDS = ['basis', 'serving_size', 'serving_unit', 'serving_label', ...self::NUTRIENTS, 'allergens', 'may_contain', 'source'];

    /** @var list<string> */
    public array $translatable = ['serving_label'];

    protected $guarded = ['id'];

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /** Evidence (label or lab report photo): private disk, staff only, never converted or public. */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('evidence')
            ->singleFile()
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
            ->useDisk((string) config('filesystems.media_private_disk', 'media_originals'));
    }

    protected function casts(): array
    {
        return [
            'basis' => NutritionBasis::class,
            'serving_unit' => ServingUnit::class,
            'energy_kcal' => 'decimal:2',
            'protein_g' => 'decimal:2',
            'carbohydrate_g' => 'decimal:2',
            'sugars_g' => 'decimal:2',
            'fat_g' => 'decimal:2',
            'saturated_fat_g' => 'decimal:2',
            'fibre_g' => 'decimal:2',
            'sodium_mg' => 'decimal:2',
            'serving_size' => 'decimal:2',
            'allergens' => 'array',
            'may_contain' => 'array',
            'source' => NutritionSource::class,
            'status' => SubmissionStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }
}
