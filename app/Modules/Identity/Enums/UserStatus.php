<?php

declare(strict_types=1);

namespace App\Modules\Identity\Enums;

enum UserStatus: string
{
    case Active = 'active';
    case PendingVerification = 'pending_verification';   // email sign-up not yet verified
    case Disabled = 'disabled';
    case PendingDeletion = 'pending_deletion';   // docs/api/account-deletion.md (DL1)
}
