<?php

namespace App\Mail;

use App\Mail\Concerns\EscapesMarkdownLinks;
use App\Models\Card;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The changes made to a followed card in one 15-minute window, in one email (ADR-26). Sent by
 * SendCardFollowerDigest, with times already in the follower's time zone (ADR-10).
 */
class CardChangesDigestMail extends Mailable implements ShouldQueue
{
    use EscapesMarkdownLinks, Queueable, SerializesModels;

    /**
     * @param  list<array{who: string, what: string, at: string}>  $changes
     */
    public function __construct(public Card $card, public array $changes) {}

    public function envelope(): Envelope
    {
        $count = count($this->changes);

        return new Envelope(
            subject: "{$count} ".($count === 1 ? 'change' : 'changes')." to \"{$this->card->title}\"",
        );
    }

    public function content(): Content
    {
        $card = $this->card->loadMissing('board.client', 'swimlane');

        return new Content(
            markdown: 'mail.card-changes-digest',
            with: [
                'cardTitle' => $this->withoutMarkdownLinks($card->title),
                'boardName' => $card->board->name,
                'swimlaneName' => $card->swimlane->name,
                'clientName' => $card->board->client->name,
                'changes' => array_map(fn (array $change): array => ['who' => $this->withoutMarkdownLinks($change['who']), 'what' => $this->withoutMarkdownLinks($change['what'])] + $change, $this->changes),
                'cardUrl' => route('client.boards.cards.show', ['client' => $card->board->client, 'board' => $card->board, 'card' => $card]),
            ],
        );
    }
}
