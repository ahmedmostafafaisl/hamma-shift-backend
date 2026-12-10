<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Enums;

/** Decision NT2. */
enum Category: string
{
    case Safety = 'safety';
    case Account = 'account';
    case Announcements = 'announcements';
    case Tips = 'tips';

    public function canOptOut(): bool
    {
        return $this === self::Announcements || $this === self::Tips;
    }

    public function onByDefault(): bool
    {
        return $this !== self::Tips;
    }
}
