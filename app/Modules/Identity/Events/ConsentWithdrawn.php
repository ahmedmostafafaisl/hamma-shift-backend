<?php

declare(strict_types=1);

namespace App\Modules\Identity\Events;

use App\Modules\Identity\Enums\ConsentPurpose;

/**
 * Dispatched synchronously inside the withdrawal transaction (ADR-007): listeners delete the
 * related data in that same transaction, so a withdrawal never succeeds while the data remains.
 * Listeners must not be queued.
 */
final readonly class ConsentWithdrawn
{
    public function __construct(
        public string $userId,
        public ConsentPurpose $purpose,
    ) {}
}
