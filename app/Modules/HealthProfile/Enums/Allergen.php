<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Enums;

/** The 14 major allergens (H4), shared with menu items (M5); to be checked against SFDA labelling rules. */
enum Allergen: string
{
    use HasCatalogLabel;

    case Gluten = 'gluten';
    case Crustaceans = 'crustaceans';
    case Eggs = 'eggs';
    case Fish = 'fish';
    case Peanuts = 'peanuts';
    case Soybeans = 'soybeans';
    case Milk = 'milk';
    case TreeNuts = 'tree_nuts';
    case Celery = 'celery';
    case Mustard = 'mustard';
    case Sesame = 'sesame';
    case Sulphites = 'sulphites';
    case Lupin = 'lupin';
    case Molluscs = 'molluscs';

    public static function catalogGroup(): string
    {
        return 'allergens';
    }
}
