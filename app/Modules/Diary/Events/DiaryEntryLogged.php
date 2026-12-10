<?php

declare(strict_types=1);

namespace App\Modules\Diary\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** ADR-008: a diary entry was logged. IDs only; no listener yet (alerts, M10). */
final readonly class DiaryEntryLogged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public string $entryId,
        public string $userId,
    ) {}
}
