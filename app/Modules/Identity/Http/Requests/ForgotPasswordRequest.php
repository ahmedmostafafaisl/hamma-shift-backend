<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

final class ForgotPasswordRequest extends AuthRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'email' => ['required_without:phone', 'prohibits:phone', 'string', 'email:rfc', 'max:191'],
            'phone' => ['required_without:email', 'string', 'max:20', 'phone:INTERNATIONAL,SA'],
        ];
    }
}
