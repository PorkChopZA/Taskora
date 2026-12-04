<?php

namespace App\Mail;

use App\Mail\Concerns\EscapesMarkdownLinks;
use App\Models\Card;
use App\Models\CommentRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Sent to the person who asked for an outside comment when the recipient answers (ADR-38), whether or not they
 * follow the card. Queued, and only after the comment is committed. Carries the comment escaped like it is on the
 * card (ADR-12).
 */
class CommentRequestAnsweredMail extends Mailable implements ShouldQueue
{
    use EscapesMarkdownLinks, Queueable, SerializesModels;

    public function __construct(public Card $card, public CommentRequest $commentRequest, public string $commentBody)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "{$this->commentRequest->recipient_email} responded to your comment request on \"{$this->card->title}\"",
        );
    }

    public function content(): Content
    {
        $card = $this->card->loadMissing('board.client');

        return new Content(
            markdown: 'mail.comment-request-answered',
            with: [
                'recipientEmail' => $this->withoutMarkdownLinks($this->commentRequest->recipient_email),
                'cardTitle' => $this->withoutMarkdownLinks($card->title),
                'boardName' => $card->board->name,
                'clientName' => $card->board->client->name,
                'reasonLines' => array_map($this->withoutMarkdownLinks(...), preg_split('/\R/u', $this->commentRequest->reason)),
                'commentLines' => array_map($this->withoutMarkdownLinks(...), preg_split('/\R/u', $this->commentBody)),
                'cardUrl' => route('client.boards.cards.show', ['client' => $card->board->client, 'board' => $card->board, 'card' => $card]).'#comments',
            ],
        );
    }
}
