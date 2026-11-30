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
 * Sent to a card's followers when someone else moves it to another swimlane (ADR-26). Queued, and only after
 * the move is committed. Holds nothing secret: the card's title, board, client, swimlanes and link.
 */
class CardMovedMail extends Mailable implements ShouldQueue
{
    use EscapesMarkdownLinks, Queueable, SerializesModels;

    public function __construct(public Card $card, public ?User $movedBy, public string $fromSwimlane, public string $toSwimlane)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "\"{$this->card->title}\" moved to {$this->toSwimlane}",
        );
    }

    public function content(): Content
    {
        $card = $this->card->loadMissing('board.client');

        return new Content(
            markdown: 'mail.card-moved',
            with: [
                'cardTitle' => $this->withoutMarkdownLinks($card->title),
                'boardName' => $card->board->name,
                'clientName' => $card->board->client->name,
                'movedByName' => $this->movedBy?->name ?? 'Someone',
                'fromSwimlane' => $this->fromSwimlane,
                'toSwimlane' => $this->toSwimlane,
                'cardUrl' => route('client.boards.cards.show', ['client' => $card->board->client, 'board' => $card->board, 'card' => $card]),
            ],
        );
    }
}
