<?php

declare(strict_types=1);

namespace App\Modules\Identity\Mail;

use App\Shared\Queue\Queues;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Sent when someone is added as staff. It carries no code or link: the person sets a password
 * with "Forgot password" on the dashboard, which proves they own the email (Step 3.3c).
 */
final class StaffInvitationMail extends Mailable implements ShouldQueue
{
    /** @var string */
    public $queue = Queues::HIGH;

    public function envelope(): Envelope
    {
        return new Envelope(subject: self::translate('identity::messages.staff_invitation_subject'));
    }

    public function content(): Content
    {
        $dir = app()->getLocale() === 'ar' ? 'rtl' : 'ltr';

        return new Content(htmlString: '<div dir="'.$dir.'"><p>'.nl2br(e(self::translate('identity::messages.staff_invitation_body'))).'</p></div>');
    }

    private static function translate(string $key): string
    {
        $text = __($key);

        return is_string($text) ? $text : $key;
    }
}
