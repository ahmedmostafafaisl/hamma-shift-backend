<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Resources;

use App\Modules\Identity\Data\LoginResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Login response (design §2). The website (session) gets no token fields.
 *
 * @property LoginResult $resource
 */
final class LoginResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $result = $this->resource;
        $token = $result->token === null ? [] : [
            'token' => $result->token,
            'token_type' => 'Bearer',
            'expires_at' => $result->expiresAt?->toIso8601ZuluString(),
        ];

        return $token + [
            'is_new_user' => $result->isNewUser,
            'user' => new UserResource($result->user),
        ];
    }
}
