<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Enums;

enum BroadcastStatus: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Sending = 'sending';
    case Sent = 'sent';
    case Cancelled = 'cancelled';

    public function editable(): bool
    {
        return $this === self::Draft || $this === self::Scheduled;
    }
}
