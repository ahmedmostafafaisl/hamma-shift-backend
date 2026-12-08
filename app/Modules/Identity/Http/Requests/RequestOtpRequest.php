<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

final class RequestOtpRequest extends AuthRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['phone' => ['required', 'string', 'max:20', 'phone:INTERNATIONAL,SA']] + $this->localeRules();
    }
}
