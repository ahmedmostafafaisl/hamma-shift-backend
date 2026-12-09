<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Enums;

/** Decision O3. Active and temporarily closed branches are public; closed ones are not. */
enum BranchStatus: string
{
    case Active = 'active';
    case TemporarilyClosed = 'temporarily_closed';
    case Closed = 'closed';

    /** @return list<string> */
    public static function visible(): array
    {
        return [self::Active->value, self::TemporarilyClosed->value];
    }
}
