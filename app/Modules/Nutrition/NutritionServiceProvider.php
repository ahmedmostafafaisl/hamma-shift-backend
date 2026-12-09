<?php

declare(strict_types=1);

namespace App\Modules\Nutrition;

use App\Modules\Nutrition\Models\MenuItem;
use App\Modules\Nutrition\Models\MenuSection;
use App\Modules\Nutrition\Models\NutritionImport;
use App\Modules\Nutrition\Models\NutritionSubmission;
use App\Modules\Nutrition\Models\Product;
use App\Modules\Nutrition\Policies\NutritionPolicy;
use App\Shared\Providers\ModuleServiceProvider;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;

/**
 * M5 Menu and nutrition: menus, products, nutrition submissions and their review, imports.
 * API contract: docs/api/nutrition.md.
 */
final class NutritionServiceProvider extends ModuleServiceProvider
{
    /** Subject types of submissions, as stored and as used in the history URL. */
    public const SUBJECT_TYPES = ['menu_item' => MenuItem::class, 'product' => Product::class];

    protected function moduleName(): string
    {
        return 'Nutrition';
    }

    public function boot(): void
    {
        parent::boot();

        Relation::morphMap(self::SUBJECT_TYPES);

        foreach ([MenuSection::class, MenuItem::class, Product::class, NutritionSubmission::class, NutritionImport::class] as $model) {
            Gate::policy($model, NutritionPolicy::class);
        }
    }
}
