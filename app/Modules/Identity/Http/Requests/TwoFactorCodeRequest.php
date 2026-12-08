<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Confirm: `code`. Challenge: `code` or `recovery_code`. */
final class TwoFactorCodeRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        if ($this->routeIs('*.confirm')) {
            return ['code' => ['required', 'string', 'digits:6']];
        }

        return [
            'code' => ['required_without:recovery_code', 'prohibits:recovery_code', 'string', 'digits:6'],
            'recovery_code' => ['required_without:code', 'string', 'max:32'],
        ];
    }
}
