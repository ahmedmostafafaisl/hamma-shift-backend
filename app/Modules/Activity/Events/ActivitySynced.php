<?php

declare(strict_types=1);

namespace App\Modules\Activity\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** ADR-008: activity days changed. IDs and dates only; no listener yet (alerts, M10). */
final readonly class ActivitySynced implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /** @param  list<string>  $dates  Y-m-d */
    public function __construct(
        public string $userId,
        public array $dates,
    ) {}
}
