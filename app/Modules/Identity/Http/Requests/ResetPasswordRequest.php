<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Validation\Rules\Password;

final class ResetPasswordRequest extends AuthRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'email' => ['required_without:phone', 'prohibits:phone', 'string', 'email:rfc', 'max:191'],
            'phone' => ['required_without:email', 'string', 'max:20', 'phone:INTERNATIONAL,SA'],
            'code' => ['required', 'string', 'digits:6'],
            'password' => ['required', 'string', 'max:128', 'confirmed', Password::min(8)->letters()->numbers()],
        ];
    }
}
