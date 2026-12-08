<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Enums\ContactKind;
use App\Modules\Identity\Exceptions\ContactUnavailableException;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\ContactNormalizer;
use App\Modules\Identity\Services\OtpService;
use App\Modules\Identity\Services\RecentAuthentication;
use Illuminate\Http\Request;

/**
 * POST /me/phone and POST /me/email (ADR-003): needs a recent authentication, then sends a code
 * to the new value. Nothing changes until the code is verified.
 */
final readonly class RequestContactChange
{
    public function __construct(
        private ContactNormalizer $contacts,
        private OtpService $otp,
        private RecentAuthentication $recent,
    ) {}

    public function execute(User $user, ContactKind $kind, string $value, Request $request): int
    {
        $this->recent->ensureRecent($request);

        $value = $kind === ContactKind::Phone ? $this->contacts->phone($value) : $this->contacts->email($value);

        if (self::isUnavailable($user, $kind, $value)) {
            throw new ContactUnavailableException;
        }

        return $this->otp->issue($kind->changePurpose(), $kind->channel(), $value, (string) $request->ip(), $user->preferredLocale(), $user->id);
    }

    /** Taken by another account, or already this account's value. Never says which. */
    public static function isUnavailable(User $user, ContactKind $kind, string $value): bool
    {
        return User::query()->where($kind->column(), $value)->exists();
    }
}
