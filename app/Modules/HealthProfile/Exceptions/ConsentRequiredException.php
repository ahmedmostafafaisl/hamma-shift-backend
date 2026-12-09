<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Exceptions;

use App\Modules\Identity\Enums\ConsentPurpose;

/** ADR-007: data for a purpose is only stored while its consent is active. */
final class ConsentRequiredException extends HealthProfileException
{
    public function __construct(ConsentPurpose $purpose)
    {
        parent::__construct(['purpose' => $purpose->value, 'current_version' => $purpose->currentVersion()]);
    }

    public function errorCode(): string
    {
        return 'CONSENT_REQUIRED';
    }

    public function status(): int
    {
        return 403;
    }
}
