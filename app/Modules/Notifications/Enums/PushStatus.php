<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Enums;

enum PushStatus: string
{
    case None = 'none';         // no phone with a push token
    case Queued = 'queued';
    case Sent = 'sent';         // at least one phone accepted it
    case Failed = 'failed';
}
