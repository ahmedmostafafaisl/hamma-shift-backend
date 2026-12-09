<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Exceptions;

use App\Shared\Exceptions\ApiException;

final class SubmissionNotPendingException extends ApiException
{
    public function errorCode(): string
    {
        return 'SUBMISSION_NOT_PENDING';
    }

    public function status(): int
    {
        return 409;
    }

    public function translationKey(): string
    {
        return 'nutrition::errors.SUBMISSION_NOT_PENDING';
    }
}
