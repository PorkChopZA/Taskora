<?php

namespace App\Mail;

use App\Enums\TicketStatus;
use App\Mail\Concerns\EscapesMarkdownLinks;
use App\Models\Client;
use App\Models\SupportTicket;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells the person who opened a support ticket that it moved to another stage, or that the support team
 * replied (ADR-31). Never carries internal notes. Administrators appear as the support team.
 */
class SupportTicketUpdatedMail extends Mailable implements ShouldQueue
{
    use EscapesMarkdownLinks, Queueable, SerializesModels;

    public function __construct(public SupportTicket $ticket, public ?TicketStatus $status, public ?string $commentBody)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->status !== null
            ? "Your support ticket #{$this->ticket->number} is now {$this->status->label()}"
            : "The support team replied to ticket #{$this->ticket->number}");
    }

    public function content(): Content
    {
        $client = Client::query()->find($this->ticket->client_id);

        return new Content(
            markdown: 'mail.support-ticket-updated',
            with: [
                'number' => $this->ticket->number,
                'subject' => $this->withoutMarkdownLinks($this->ticket->subject),
                'status' => $this->status,
                'commentLines' => $this->commentBody === null ? [] : array_map($this->withoutMarkdownLinks(...), preg_split('/\R/u', $this->commentBody)),
                'ticketUrl' => route('client.support.show', ['client' => $client, 'supportTicket' => $this->ticket]),
            ],
        );
    }
}
