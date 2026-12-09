<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ConfirmIdentityRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'password' => ['required_without:code', 'prohibits:code', 'string', 'max:128'],
            'code' => ['required_without:password', 'string', 'digits:6'],
        ];
    }
}
