<?php

namespace App\Mail;

use App\Mail\Concerns\EscapesMarkdownLinks;
use App\Models\Card;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Sent to a card's followers when someone else comments on it (ADR-26). Queued, and only after the comment is
 * committed. Carries the comment as it was written, escaped like it is on the card (ADR-12). A comment from someone
 * outside the client (ADR-38) has no user; $outsideAuthor names them instead.
 */
class CardCommentedMail extends Mailable implements ShouldQueue
{
    use EscapesMarkdownLinks, Queueable, SerializesModels;

    public function __construct(public Card $card, public ?User $author, public string $commentBody, public ?string $outsideAuthor = null)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->authorName()." commented on \"{$this->card->title}\"",
        );
    }

    public function content(): Content
    {
        $card = $this->card->loadMissing('board.client');

        return new Content(
            markdown: 'mail.card-commented',
            with: [
                'cardTitle' => $this->withoutMarkdownLinks($card->title),
                'boardName' => $card->board->name,
                'clientName' => $card->board->client->name,
                'authorName' => $this->withoutMarkdownLinks($this->authorName()),
                'commentLines' => array_map($this->withoutMarkdownLinks(...), preg_split('/\R/u', $this->commentBody)),
                'cardUrl' => route('client.boards.cards.show', ['client' => $card->board->client, 'board' => $card->board, 'card' => $card]).'#comments',
            ],
        );
    }

    private function authorName(): string
    {
        return $this->outsideAuthor ?? $this->author?->name ?? 'Someone';
    }
}
