<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Enums\ContactKind;
use App\Modules\Identity\Exceptions\LastVerifiedContactException;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\RecentAuthentication;
use Illuminate\Http\Request;

/**
 * DELETE /me/phone and DELETE /me/email (ADR-003): allowed only while the other contact is
 * verified. Removing the email also removes the password (password sign-in needs an email).
 */
final readonly class RemoveContact
{
    public function __construct(private RecentAuthentication $recent) {}

    public function execute(User $user, ContactKind $kind, Request $request): User
    {
        $this->recent->ensureRecent($request);

        $other = $kind->other();

        if ($user->getAttribute($other->column()) === null || $user->getAttribute($other->verifiedColumn()) === null) {
            throw new LastVerifiedContactException;
        }

        $changes = [$kind->column() => null, $kind->verifiedColumn() => null];

        if ($kind === ContactKind::Email) {
            $changes['password'] = null;
        }

        $user->forceFill($changes)->save();

        return $user;
    }
}
