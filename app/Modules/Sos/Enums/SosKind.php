<?php

declare(strict_types=1);

namespace App\Modules\Sos\Enums;

/** Decision S13. */
enum SosKind: string
{
    case Medical = 'medical';
    case Injury = 'injury';
    case Lost = 'lost';
    case Heat = 'heat';
    case Other = 'other';
}
