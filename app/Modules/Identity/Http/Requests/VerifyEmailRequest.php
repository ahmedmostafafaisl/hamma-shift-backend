<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

final class VerifyEmailRequest extends AuthRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email:rfc', 'max:191'],
            'code' => ['required', 'string', 'digits:6'],
        ] + $this->deviceRules();
    }
}
