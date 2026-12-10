<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Enums;

enum ServingUnit: string
{
    case Gram = 'g';
    case Millilitre = 'ml';
    case Piece = 'piece';
}
