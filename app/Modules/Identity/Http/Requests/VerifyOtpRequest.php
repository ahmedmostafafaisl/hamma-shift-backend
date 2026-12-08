<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

final class VerifyOtpRequest extends AuthRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:20', 'phone:INTERNATIONAL,SA'],
            'code' => ['required', 'string', 'digits:6'],
            'terms_accepted' => ['sometimes', 'boolean'],
        ] + $this->deviceRules() + $this->localeRules();
    }
}
