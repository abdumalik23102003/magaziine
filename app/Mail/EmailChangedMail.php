<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Eski email manziliga: hisob emaili almashtirilgani haqida ogohlantirish. */
class EmailChangedMail extends Mailable
{
    public function __construct(public readonly string $newEmail) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your '.config('app.name').' email was changed');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.email-changed');
    }
}
