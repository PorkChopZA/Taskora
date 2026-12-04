<?php

namespace App\Mail;

use App\Mail\Concerns\EscapesMarkdownLinks;
use App\Models\CommentRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Asks someone outside the client for one comment on a card (ADR-38): the sender's reason first, then the link. Sent
 * at once rather than queued, so the plain token is never stored in the jobs table. The sender's email address is not
 * shown.
 */
class CommentRequestMail extends Mailable
{
    use EscapesMarkdownLinks, Queueable, SerializesModels;

    public function __construct(public CommentRequest $commentRequest, public string $token) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->senderName().' asks for your comment',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.comment-request',
            with: [
                'senderName' => $this->withoutMarkdownLinks($this->senderName()),
                'clientName' => $this->withoutMarkdownLinks($this->commentRequest->client->name),
                'reasonLines' => array_map($this->withoutMarkdownLinks(...), preg_split('/\R/u', $this->commentRequest->reason)),
                'cardUrl' => route('comment-requests.show', $this->token),
                'expiresAt' => $this->commentRequest->expires_at,
            ],
        );
    }

    private function senderName(): string
    {
        return $this->commentRequest->requester?->name ?? 'Someone';
    }
}
