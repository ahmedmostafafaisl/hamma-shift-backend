<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** `push_token`: the FCM/APNs token of this phone, or null to stop pushes. */
final class PushTokenRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['push_token' => ['present', 'nullable', 'string', 'min:20', 'max:4096']];
    }
}
