<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Enums;

/** ADR-002 verification status, plus `superseded` for verified values later replaced. */
enum SubmissionStatus: string
{
    case Pending = 'pending';
    case Verified = 'verified';
    case Rejected = 'rejected';
    case Superseded = 'superseded';
}
