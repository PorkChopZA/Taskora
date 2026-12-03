<?php

namespace App\Mail;

use App\Models\Client;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells a client's administrators about their plan (ADR-33): a failed payment and its grace period, or the plan
 * becoming read-only. Holds no payment details.
 */
class BillingNoticeMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * @param  list<string>  $lines
     */
    public function __construct(public Client $client, public string $heading, public array $lines)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->heading);
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.billing-notice',
            with: [
                'clientName' => $this->client->name,
                'lines' => $this->lines,
                'planUrl' => route('client.plan.show', ['client' => $this->client]),
            ],
        );
    }
}
