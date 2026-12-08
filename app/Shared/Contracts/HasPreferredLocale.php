<?php

declare(strict_types=1);

namespace App\Shared\Contracts;

/** Implemented by the authenticated user model so the shared kernel can respect their language (ADR-006). */
interface HasPreferredLocale
{
    public function preferredLocale(): string;
}
