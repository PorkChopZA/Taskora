<?php

namespace App\Models;

use App\Enums\TicketAuthor;
use App\Enums\TicketMessageKind;
use App\Enums\TicketStatus;
use App\Models\Concerns\BelongsToClient;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry on a support ticket's timeline (ADR-31). Written only by App\Support\SupportTickets.
 */
class SupportTicketMessage extends Model
{
    use BelongsToClient, HasUuids;

    public const BODY_MAX = 5000;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'author' => TicketAuthor::class,
            'kind' => TicketMessageKind::class,
            'status' => TicketStatus::class,
        ];
    }

    /**
     * @return BelongsTo<SupportTicket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'support_ticket_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * On an assignment entry: who the ticket went to (null when it was unassigned).
     *
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }
}
