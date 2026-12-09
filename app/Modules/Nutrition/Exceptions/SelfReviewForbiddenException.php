<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Exceptions;

use App\Shared\Exceptions\ApiException;

final class SelfReviewForbiddenException extends ApiException
{
    public function errorCode(): string
    {
        return 'SELF_REVIEW_FORBIDDEN';
    }

    public function status(): int
    {
        return 403;
    }

    public function translationKey(): string
    {
        return 'nutrition::errors.SELF_REVIEW_FORBIDDEN';
    }
}
