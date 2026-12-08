<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

/** A single email field: resend verification code. */
final class EmailRequest extends AuthRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['email' => ['required', 'string', 'email:rfc', 'max:191']];
    }
}
