<?php

declare(strict_types=1);

namespace App\Modules\Identity\Jobs;

use App\Modules\Identity\Contracts\SmsSender;
use App\Modules\Identity\Enums\ContactKind;
use App\Modules\Identity\Mail\SecurityNoticeMail;
use App\Shared\Queue\Queues;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/**
 * ADR-003: the old phone or email is told when the account's contact changes.
 * Encrypted because the payload holds the old contact.
 */
final class SendSecurityNotice implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly ContactKind $oldContactKind,
        public readonly string $oldContact,
        public readonly ContactKind $changed,
        public readonly string $locale,
    ) {
        $this->onQueue(Queues::HIGH);
    }

    public function handle(SmsSender $sms): void
    {
        $key = "identity::messages.notice_{$this->changed->value}_changed";

        if ($this->oldContactKind === ContactKind::Phone) {
            $message = __($key, [], $this->locale);
            $sms->send($this->oldContact, is_string($message) ? $message : $key);

            return;
        }

        Mail::to($this->oldContact)
            ->locale($this->locale)
            ->send(new SecurityNoticeMail('identity::messages.notice_email_changed_subject', 'identity::messages.notice_email_changed_body'));
    }
}
