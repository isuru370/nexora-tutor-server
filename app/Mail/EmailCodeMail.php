<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** "Your Nexora Tutor email code is 123456" */
class EmailCodeMail extends Mailable
{
    use Queueable;

    public function __construct(public string $code, public string $name)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your Nexora Tutor email code: '.$this->code);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.email-code');
    }
}
