<?php

namespace App\Mail;

use App\Models\Card;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Sent when someone else assigns you to a card (ADR-11, plan Q7). Queued, and only after the assignment is
 * committed. Holds nothing secret: the card's title, board, client and link.
 */
class CardAssignedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Card $card, public User $assignedBy)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "{$this->assignedBy->name} assigned you to \"{$this->card->title}\"",
        );
    }

    public function content(): Content
    {
        $card = $this->card->loadMissing('board.client', 'swimlane');

        return new Content(
            markdown: 'mail.card-assigned',
            with: [
                'cardTitle' => $card->title,
                'boardName' => $card->board->name,
                'swimlaneName' => $card->swimlane->name,
                'clientName' => $card->board->client->name,
                'assignedByName' => $this->assignedBy->name,
                'dueOn' => $card->due_on,
                'cardUrl' => route('client.boards.cards.show', ['client' => $card->board->client, 'board' => $card->board, 'card' => $card]),
            ],
        );
    }
}
