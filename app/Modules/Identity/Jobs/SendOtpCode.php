<?php

declare(strict_types=1);

namespace App\Modules\Identity\Jobs;

use App\Modules\Identity\Contracts\SmsSender;
use App\Modules\Identity\Enums\OtpChannel;
use App\Modules\Identity\Enums\OtpPurpose;
use App\Modules\Identity\Mail\OtpCodeMail;
use App\Shared\Queue\Queues;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/**
 * Delivers a one-time code on the `high` queue (ADR-008).
 *
 * ShouldBeEncrypted: the payload (phone/email and code) is encrypted while it sits in Redis,
 * so neither Horizon's dashboard nor a Redis dump shows it.
 */
final class SendOtpCode implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly OtpChannel $channel,
        public readonly OtpPurpose $purpose,
        public readonly string $destination,
        public readonly string $code,
        public readonly string $locale,
        public readonly int $minutes,
    ) {
        $this->onQueue(Queues::HIGH);
    }

    public function handle(SmsSender $sms): void
    {
        if ($this->channel === OtpChannel::Sms) {
            $message = __('identity::messages.otp_sms', ['code' => $this->code, 'minutes' => $this->minutes], $this->locale);
            $sms->send($this->destination, is_string($message) ? $message : $this->code);

            return;
        }

        Mail::to($this->destination)
            ->locale($this->locale)
            ->send(new OtpCodeMail($this->purpose, $this->code, $this->minutes));
    }
}
