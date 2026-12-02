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
 * Tells a platform administrator that another administrator assigned a support ticket to them (ADR-31).
 */
class SupportTicketAssignedMail extends Mailable implements ShouldQueue
{
    use EscapesMarkdownLinks, Queueable, SerializesModels;

    public function __construct(public SupportTicket $ticket, public User $assignedBy)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->assignedBy->name} assigned support ticket #{$this->ticket->number} to you");
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.support-ticket-assigned',
            with: [
                'number' => $this->ticket->number,
                'subject' => $this->withoutMarkdownLinks($this->ticket->subject),
                'clientName' => $this->ticket->client()->withoutGlobalScopes()->value('name') ?? 'a client',
                'assignedByName' => $this->assignedBy->name,
                'ticketUrl' => route('admin.support.show', $this->ticket),
            ],
        );
    }
}
