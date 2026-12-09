<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Enums;

/** Emergency contact relationship (H6). */
enum Relationship: string
{
    use HasCatalogLabel;

    case Spouse = 'spouse';
    case Parent = 'parent';
    case Child = 'child';
    case Sibling = 'sibling';
    case Relative = 'relative';
    case Friend = 'friend';
    case GroupLeader = 'group_leader';
    case Other = 'other';

    public static function catalogGroup(): string
    {
        return 'relationships';
    }
}
