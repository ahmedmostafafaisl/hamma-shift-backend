<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Policies;

use App\Modules\Identity\Models\User;

/**
 * Decision N6: menus.manage for menus, products and submissions; menus.import for imports;
 * nutrition.verify for the review queue. Public reads need no policy (guests).
 */
final class NutritionPolicy
{
    public function manage(User $user): bool
    {
        return $user->checkPermissionTo('menus.manage');
    }

    public function import(User $user): bool
    {
        return $user->checkPermissionTo('menus.import');
    }

    public function verify(User $user): bool
    {
        return $user->checkPermissionTo('nutrition.verify');
    }
}
