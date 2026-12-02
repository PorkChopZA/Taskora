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
 * Tells every platform administrator that someone in a client opened a support ticket (ADR-31). Queued, and
 * only after the ticket is committed.
 */
class NewSupportTicketMail extends Mailable implements ShouldQueue
{
    use EscapesMarkdownLinks, Queueable, SerializesModels;

    public function __construct(public SupportTicket $ticket, public User $opener, public string $messageBody)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Support ticket #{$this->ticket->number}: {$this->ticket->subject}");
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.support-ticket-opened',
            with: [
                'number' => $this->ticket->number,
                'subject' => $this->withoutMarkdownLinks($this->ticket->subject),
                'category' => $this->ticket->category->label(),
                'clientName' => $this->ticket->client()->withoutGlobalScopes()->value('name') ?? 'a client',
                'openerName' => $this->opener->name,
                'messageLines' => array_map($this->withoutMarkdownLinks(...), preg_split('/\R/u', $this->messageBody)),
                'ticketUrl' => route('admin.support.show', $this->ticket),
            ],
        );
    }
}
