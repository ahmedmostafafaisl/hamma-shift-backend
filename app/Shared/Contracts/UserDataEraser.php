<?php

declare(strict_types=1);

namespace App\Shared\Contracts;

/**
 * ADR-007 account deletion: every module that stores a user's data implements this and tags it
 * with UserDataEraser::TAG. The deletion flow (its own step) calls them all.
 *
 * Implementations must be idempotent: erasing an already-erased user does nothing.
 */
interface UserDataEraser
{
    public const TAG = 'user-data-erasers';

    public function erase(string $userId): void;
}
