<?php

namespace App\Console\Commands;

use App\Enums\TicketStatus;
use App\Models\SupportTicket;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Deletes support tickets that were completed more than SupportTicket::RETENTION_MONTHS ago, with their
 * timelines (ADR-31). Scheduled daily in routes/console.php.
 */
#[Signature('support:prune')]
#[Description('Delete support tickets completed more than 12 months ago')]
class PruneSupportTickets extends Command
{
    public function handle(): int
    {
        $deleted = SupportTicket::query()
            ->withoutGlobalScopes()
            ->where('status', TicketStatus::Completed)
            ->where('completed_at', '<', now()->subMonths(SupportTicket::RETENTION_MONTHS))
            ->delete();

        $this->info("Deleted {$deleted} completed support ".str('ticket')->plural($deleted).'.');

        return self::SUCCESS;
    }
}
