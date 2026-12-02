<?php

namespace App\Models;

use App\Enums\TicketCategory;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Concerns\BelongsToClient;
use Database\Factories\SupportTicketFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A support ticket from someone in a client to the platform administrators (ADR-31). Open it, comment, add
 * notes and change it only through App\Support\SupportTickets. Its address and "#123456" use a random 6-digit
 * number, unique across all tickets, generated as Card IDs are (ADR-18).
 */
class SupportTicket extends Model
{
    /** @use HasFactory<SupportTicketFactory> */
    use BelongsToClient, HasFactory, HasUuids;

    public const NUMBER_MIN = 100000;

    public const NUMBER_MAX = 999999;

    public const SUBJECT_MAX = 150;

    /**
     * Completed tickets are deleted this long after they were completed (support:prune).
     */
    public const RETENTION_MONTHS = 12;

    /**
     * The columns' defaults, known before saving (KN-5).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'priority' => 'normal',
        'opener_seen' => true,
        'admin_unread' => false,
    ];

    protected static function booted(): void
    {
        static::creating(function (SupportTicket $ticket): void {
            $ticket->number ??= self::unusedNumber();
        });
    }

    public static function unusedNumber(): int
    {
        do {
            $number = random_int(self::NUMBER_MIN, self::NUMBER_MAX);
        } while (self::query()->withoutGlobalScopes()->where('number', $number)->exists());

        return $number;
    }

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    /**
     * The administration pages find a ticket by its number alone; a deleted client's tickets are not found.
     * Client pages find it through the client's own tickets instead (scoped bindings).
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        return $this->resolveRouteBindingQuery($this->newQuery(), $value, $field)->whereHas('client')->first();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'category' => TicketCategory::class,
            'priority' => TicketPriority::class,
            'opener_seen' => 'boolean',
            'admin_unread' => 'boolean',
            'viewed_at' => 'datetime',
            'completed_at' => 'datetime',
            'last_activity_at' => 'datetime',
        ];
    }

    public function isCompleted(): bool
    {
        return $this->status === TicketStatus::Completed;
    }

    /**
     * Tickets still waiting for work.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', TicketStatus::open());
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeCompleted(Builder $query): void
    {
        $query->where('status', TicketStatus::Completed);
    }

    /**
     * The tickets this person opened that someone else has changed since they last looked (ADR-31): the count
     * on their Support item.
     *
     * @param  Builder<self>  $query
     */
    public function scopeChangedSinceSeenBy(Builder $query, User $opener): void
    {
        $query->where('opened_by', $opener->getKey())->where('opener_seen', false);
    }

    /**
     * Whether this person opened the ticket and hasn't seen its latest change.
     */
    public function hasUnseenChangesFor(User $user): bool
    {
        return $this->opened_by === $user->getKey() && ! $this->opener_seen;
    }

    /**
     * The tickets this person may see in the client (ADR-31): every ticket for the client's administrators and
     * platform administrators, otherwise only the ones they opened. The same rule as SupportTicketPolicy::view.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user, Client $client): void
    {
        if (! $user->can('manage-members', $client)) {
            $query->where('opened_by', $user->getKey());
        }
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * The timeline, oldest first.
     *
     * @return HasMany<SupportTicketMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(SupportTicketMessage::class)->oldest()->oldest('id');
    }
}
