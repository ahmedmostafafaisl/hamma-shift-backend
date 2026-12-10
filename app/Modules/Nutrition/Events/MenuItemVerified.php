<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * ADR-008: new nutrition values were verified (decision D10 of the diary design). Raised for menu
 * items and products alike, after commit, with IDs only.
 */
final readonly class MenuItemVerified implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public string $submissionId,
        public string $subjectType,     // menu_item | product
        public string $subjectId,
    ) {}
}
