<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Enums\ContactKind;
use App\Modules\Identity\Exceptions\ContactUnavailableException;
use App\Modules\Identity\Exceptions\OtpInvalidException;
use App\Modules\Identity\Jobs\SendSecurityNotice;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\ContactNormalizer;
use App\Modules\Identity\Services\OtpService;
use App\Modules\Identity\Services\UserSessions;
use App\Shared\Contracts\Notifier;
use App\Shared\Notifications\NotificationMessage;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * POST /me/phone/verify and POST /me/email/verify (ADR-003): saves the new contact, signs out
 * every other device and session, and tells the old contact (if any).
 */
final readonly class VerifyContactChange
{
    public function __construct(
        private ContactNormalizer $contacts,
        private OtpService $otp,
        private UserSessions $sessions,
        private Notifier $notifier,
    ) {}

    public function execute(User $user, ContactKind $kind, string $value, string $code, Request $request): User
    {
        $value = $kind === ContactKind::Phone ? $this->contacts->phone($value) : $this->contacts->email($value);
        $otp = $this->otp->verify($kind->changePurpose(), $value, $code);

        if ($otp->user_id !== $user->id) {
            throw new OtpInvalidException;
        }

        if (RequestContactChange::isUnavailable($user, $kind, $value)) {
            throw new ContactUnavailableException;
        }

        $old = $user->getAttribute($kind->column());

        try {
            DB::transaction(function () use ($otp, $user, $kind, $value, $request): void {
                $this->otp->consume($otp);
                $user->forceFill([$kind->column() => $value, $kind->verifiedColumn() => now()])->save();
                $this->sessions->revokeOthers($user, $request);

                // Decision NT8: also in the inbox (and on the phone that made the change).
                $this->notifier->notify($user->id, new NotificationMessage(
                    category: 'account',
                    type: "account.{$kind->value}_changed",
                    titleKey: 'identity::messages.notification_contact_changed_title',
                    bodyKey: $kind === ContactKind::Phone ? 'identity::messages.notice_phone_changed' : 'identity::messages.notice_email_changed_body',
                ));
            });
        } catch (UniqueConstraintViolationException) {
            throw new ContactUnavailableException;     // another account took it meanwhile
        }

        if (is_string($old)) {
            SendSecurityNotice::dispatch($kind, $old, $kind, $user->preferredLocale());
        }

        return $user;
    }
}
