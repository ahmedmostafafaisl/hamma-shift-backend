<?php

declare(strict_types=1);

namespace App\Modules\Identity\Mail;

use App\Shared\Queue\Queues;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Decision D2: someone tried to register with an email that already has an account. The owner
 * is told; the person registering sees the same answer as for a new email.
 */
final class RegistrationAttemptMail extends Mailable implements ShouldQueue
{
    public function __construct()
    {
        $this->onQueue(Queues::HIGH);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: self::text('identity::messages.registration_attempt_subject'));
    }

    public function content(): Content
    {
        $dir = app()->getLocale() === 'ar' ? 'rtl' : 'ltr';

        return new Content(htmlString: '<div dir="'.$dir.'"><p>'.nl2br(e(self::text('identity::messages.registration_attempt_body'))).'</p></div>');
    }

    private static function text(string $key): string
    {
        $text = __($key);

        return is_string($text) ? $text : $key;
    }
}
