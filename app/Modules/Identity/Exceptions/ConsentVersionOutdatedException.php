<?php

declare(strict_types=1);

namespace App\Modules\Identity\Exceptions;

/** The app showed an older consent text than the current one. */
final class ConsentVersionOutdatedException extends IdentityException
{
    public function __construct(string $currentVersion)
    {
        parent::__construct(['current_version' => $currentVersion]);
    }

    public function errorCode(): string
    {
        return 'CONSENT_VERSION_OUTDATED';
    }

    public function status(): int
    {
        return 409;
    }
}
