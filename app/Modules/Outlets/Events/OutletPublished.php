<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** ADR-008 normal event, dispatched after commit; carries the ID only. */
final readonly class OutletPublished implements ShouldDispatchAfterCommit
{
    public function __construct(public string $outletId) {}
}
