<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

/** POST /auth/deletion/cancel (DL2). */
final class CancelDeletionRequest extends AuthRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['cancel_token' => ['required', 'string', 'size:48']] + $this->deviceRules();
    }
}
