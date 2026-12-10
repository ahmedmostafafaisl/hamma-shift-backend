<?php

declare(strict_types=1);

namespace App\Modules\Identity\Jobs;

use App\Modules\Identity\Mail\SecurityNoticeMail;
use App\Shared\Contracts\SmsSender;
use App\Shared\Queue\Queues;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/** Account deletion notices (ADR-007 step 1): SMS to the phone, or email when there is no phone. */
final class SendAccountNotice implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @param  string  $notice  deletion_requested | deletion_cancelled */
    public function __construct(
        public readonly ?string $phone,
        public readonly ?string $email,
        public readonly string $notice,
        public readonly string $locale,
    ) {
        $this->onQueue(Queues::HIGH);
    }

    public function handle(SmsSender $sms): void
    {
        $key = "identity::messages.notice_{$this->notice}";

        if ($this->phone !== null) {
            $message = __($key, [], $this->locale);
            $sms->send($this->phone, is_string($message) ? $message : $key);

            return;
        }

        if ($this->email !== null) {
            Mail::to($this->email)->locale($this->locale)->send(new SecurityNoticeMail($key.'_subject', $key));
        }
    }
}
