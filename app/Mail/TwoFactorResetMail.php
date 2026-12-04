<?php

namespace App\Mail;

use App\Models\Client;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells a user that an administrator reset their two-factor sign-in (ADR-37), so a reset they didn't ask for
 * doesn't go unnoticed.
 */
class TwoFactorResetMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public User $user, public User $resetBy, public Client $client) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your two-factor authentication was reset on '.config('app.name'),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.two-factor-reset',
            with: [
                'resetByName' => $this->resetBy->name,
                'clientName' => $this->client->name,
                'mustSetUp' => $this->user->mustUseTwoFactor(),
                'signInUrl' => route('login'),
            ],
        );
    }
}
