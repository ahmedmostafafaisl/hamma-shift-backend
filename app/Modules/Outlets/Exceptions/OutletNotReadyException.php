<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Exceptions;

/** Publishing rules (docs/api/outlets.md §5); `details.missing` lists what is missing. */
final class OutletNotReadyException extends OutletException
{
    /** @param  list<string>  $missing */
    public function __construct(array $missing)
    {
        parent::__construct(['missing' => $missing]);
    }

    public function errorCode(): string
    {
        return 'OUTLET_NOT_READY';
    }

    public function status(): int
    {
        return 422;
    }
}
