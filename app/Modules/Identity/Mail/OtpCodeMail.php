<?php

declare(strict_types=1);

namespace App\Modules\Identity\Mail;

use App\Modules\Identity\Enums\OtpPurpose;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Email carrying a one-time code. Sent synchronously from the encrypted SendOtpCode job. */
final class OtpCodeMail extends Mailable
{
    public function __construct(
        public readonly OtpPurpose $purpose,
        public readonly string $code,
        public readonly int $minutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: self::translate("identity::messages.otp_mail_subject.{$this->purpose->value}"));
    }

    public function content(): Content
    {
        $body = self::translate('identity::messages.otp_mail_body', ['code' => $this->code, 'minutes' => $this->minutes]);
        $dir = app()->getLocale() === 'ar' ? 'rtl' : 'ltr';

        return new Content(htmlString: '<div dir="'.$dir.'"><p>'.nl2br(e($body)).'</p></div>');
    }

    /** @param  array<string, string|int>  $replace */
    private static function translate(string $key, array $replace = []): string
    {
        $text = __($key, $replace);

        return is_string($text) ? $text : $key;
    }
}
