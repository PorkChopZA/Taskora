<?php

namespace App\Mail;

use App\Models\Invitation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The invitation email (ADR-6). Sent straight away, not queued, because the plain token must not be
 * stored anywhere, including the jobs table.
 */
class InvitationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Invitation $invitation, public string $token) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "You're invited to {$this->invitation->client->name} on ".config('app.name'),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.invitation',
            with: [
                'clientName' => $this->invitation->client->name,
                'roleLabel' => $this->invitation->role->label(),
                'inviterName' => $this->invitation->inviter?->name,
                'acceptUrl' => route('invitations.show', $this->token),
                'expiresAt' => $this->invitation->expires_at,
            ],
        );
    }
}
