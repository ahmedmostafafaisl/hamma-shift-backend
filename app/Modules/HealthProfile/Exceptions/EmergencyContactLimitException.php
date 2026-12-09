<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Exceptions;

use App\Modules\HealthProfile\Models\EmergencyContact;

final class EmergencyContactLimitException extends HealthProfileException
{
    public function __construct()
    {
        parent::__construct(['max' => EmergencyContact::MAX_PER_USER]);
    }

    public function errorCode(): string
    {
        return 'EMERGENCY_CONTACT_LIMIT';
    }

    public function status(): int
    {
        return 422;
    }
}
