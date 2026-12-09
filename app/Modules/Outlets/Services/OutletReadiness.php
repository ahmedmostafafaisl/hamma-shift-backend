<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Services;

use App\Modules\Outlets\Enums\BranchStatus;
use App\Modules\Outlets\Models\Branch;
use App\Modules\Outlets\Models\Outlet;

/** Publishing rules (docs/api/outlets.md §5). Returns the missing items, empty when ready. */
final class OutletReadiness
{
    /** @return list<string> */
    public function missing(Outlet $outlet): array
    {
        $missing = [];

        foreach (['ar', 'en'] as $locale) {
            if ((string) $outlet->getTranslation('name', $locale, false) === '') {
                $missing[] = "name.{$locale}";
            }
        }

        if ($outlet->getFirstMedia('logo') === null) {
            $missing[] = 'logo';
        }

        $hasOpenBranch = Branch::query()
            ->where('outlet_id', $outlet->id)
            ->where('status', BranchStatus::Active->value)
            ->where(fn ($q) => $q->where('is_open_24h', true)->orWhereHas('hours'))
            ->exists();

        if (! $hasOpenBranch) {
            $missing[] = 'active_branch_with_hours';
        }

        return $missing;
    }
}
