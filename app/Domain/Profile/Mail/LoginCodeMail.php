<?php

namespace App\Domain\Profile\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class LoginCodeMail extends Mailable
{
    public function __construct(public string $code, public int $minutes, public string $lang = 'uz')
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: match ($this->lang) {
            'ru' => 'Код для входа в Profile Builder',
            'en' => 'Your Profile Builder sign-in code',
            default => 'Profile Builder kirish kodi',
        });
    }

    public function content(): Content
    {
        return new Content(text: 'profile.mail.login-code', with: ['code' => $this->code, 'minutes' => $this->minutes, 'lang' => $this->lang]);
    }
}
