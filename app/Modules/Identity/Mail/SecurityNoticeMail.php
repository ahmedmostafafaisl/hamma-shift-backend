<?php

declare(strict_types=1);

namespace App\Modules\Identity\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A short security notice (contact changed). Sent from the encrypted SendSecurityNotice job. */
final class SecurityNoticeMail extends Mailable
{
    public function __construct(
        public readonly string $subjectKey,
        public readonly string $bodyKey,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: self::translate($this->subjectKey));
    }

    public function content(): Content
    {
        $dir = app()->getLocale() === 'ar' ? 'rtl' : 'ltr';

        return new Content(htmlString: '<div dir="'.$dir.'"><p>'.nl2br(e(self::translate($this->bodyKey))).'</p></div>');
    }

    private static function translate(string $key): string
    {
        $text = __($key);

        return is_string($text) ? $text : $key;
    }
}
