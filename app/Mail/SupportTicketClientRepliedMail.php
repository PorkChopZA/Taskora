<?php

namespace App\Mail;

use App\Mail\Concerns\EscapesMarkdownLinks;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells the assigned platform administrator, or every one while the ticket is unassigned, that someone in the
 * client commented on a support ticket (ADR-31).
 */
class SupportTicketClientRepliedMail extends Mailable implements ShouldQueue
{
    use EscapesMarkdownLinks, Queueable, SerializesModels;

    public function __construct(public SupportTicket $ticket, public User $author, public string $commentBody)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "New reply on support ticket #{$this->ticket->number}: {$this->ticket->subject}");
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.support-ticket-client-replied',
            with: [
                'number' => $this->ticket->number,
                'subject' => $this->withoutMarkdownLinks($this->ticket->subject),
                'clientName' => $this->ticket->client()->withoutGlobalScopes()->value('name') ?? 'a client',
                'authorName' => $this->author->name,
                'commentLines' => array_map($this->withoutMarkdownLinks(...), preg_split('/\R/u', $this->commentBody)),
                'ticketUrl' => route('admin.support.show', $this->ticket),
            ],
        );
    }
}
