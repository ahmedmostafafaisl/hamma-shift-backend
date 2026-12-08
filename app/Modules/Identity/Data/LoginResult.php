<?php

declare(strict_types=1);

namespace App\Modules\Identity\Data;

use App\Modules\Identity\Models\User;
use Illuminate\Support\Carbon;

/** Outcome of a successful sign-in. Token fields are null for website (session) sign-ins. */
final readonly class LoginResult
{
    public function __construct(
        public User $user,
        public bool $isNewUser,
        public ?string $token = null,
        public ?Carbon $expiresAt = null,
    ) {}
}
