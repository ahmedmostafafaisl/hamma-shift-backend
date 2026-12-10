<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Menu items and products: every set of values is a submission; `current_nutrition_id` points at
 * the verified one shown to users (decision N2).
 *
 * @property string|null $current_nutrition_id
 */
trait HasNutrition
{
    /** @return BelongsTo<NutritionSubmission, $this> */
    public function currentNutrition(): BelongsTo
    {
        return $this->belongsTo(NutritionSubmission::class, 'current_nutrition_id');
    }

    /** @return MorphMany<NutritionSubmission, $this> */
    public function nutritionSubmissions(): MorphMany
    {
        return $this->morphMany(NutritionSubmission::class, 'subject');
    }

    /**
     * The latest submission waiting for review, if any.
     *
     * @return MorphOne<NutritionSubmission, $this>
     */
    public function pendingNutrition(): MorphOne
    {
        return $this->morphOne(NutritionSubmission::class, 'subject')
            ->ofMany(['id' => 'max'], fn (Builder $q) => $q->where('status', 'pending'));
    }
}
