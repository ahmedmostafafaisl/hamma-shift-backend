<?php

declare(strict_types=1);

namespace App\Shared\Nutrition;

/**
 * The 14 major allergens (decision H4, shared by decision N4): menu items (M5) and a user's
 * allergies (M2) use exactly these codes. To be checked against SFDA labelling rules before launch.
 * Labels: lang/{ar,en}/allergens.php.
 */
enum Allergen: string
{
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

    public function label(): string
    {
        $label = __('allergens.'.$this->value);

        return is_string($label) ? $label : $this->value;
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_map(fn (self $a): string => $a->value, self::cases());
    }
}
