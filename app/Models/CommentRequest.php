<?php

namespace App\Models;

use App\Billing\PlanLimits;
use App\Models\Concerns\BelongsToClient;
use Database\Factories\CommentRequestFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A request for one comment on a card from someone outside the client (ADR-38). The recipient opens the card through
 * an emailed link, sees only what the sender ticked, and can comment once. The plain token only ever exists in the
 * emailed link; the table stores its SHA-256 hash.
 */
class CommentRequest extends Model
{
    /** @use HasFactory<CommentRequestFactory> */
    use BelongsToClient, HasFactory, HasUuids;

    public const EXPIRES_AFTER_DAYS = 30;

    public const REASON_MAX_LENGTH = 2000;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'show_title' => 'boolean',
            'show_description' => 'boolean',
            'show_comments' => 'boolean',
            'expires_at' => 'datetime',
            'commented_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public static function newToken(): string
    {
        return bin2hex(random_bytes(20));
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * The request a link's token belongs to, from any client: the recipient isn't signed in.
     */
    public static function findByToken(string $token): ?self
    {
        return static::query()->withoutGlobalScopes()->where('token_hash', static::hashToken($token))->first();
    }

    /**
     * @return BelongsTo<Card, $this>
     */
    public function card(): BelongsTo
    {
        return $this->belongsTo(Card::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * The recipient's one comment, once they have written it.
     *
     * @return HasOne<CardComment, $this>
     */
    public function comment(): HasOne
    {
        return $this->hasOne(CardComment::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeWaiting(Builder $query): void
    {
        $query->whereNull('commented_at')->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function hasComment(): bool
    {
        return $this->commented_at !== null;
    }

    public function isWaiting(): bool
    {
        return ! $this->hasComment() && ! $this->isRevoked() && ! $this->isExpired();
    }

    /**
     * Waiting, Commented, Expired or Revoked, as the card's Comments tab shows it.
     */
    public function statusLabel(): string
    {
        return match (true) {
            $this->hasComment() => 'Commented',
            $this->isRevoked() => 'Revoked',
            $this->isExpired() => 'Expired',
            default => 'Waiting',
        };
    }

    /**
     * Whether the link still opens the card: not expired or revoked, the card and its board not archived, and the
     * client neither suspended nor read-only. A request that has its comment still opens, read-only, until it expires.
     */
    public function isOpen(PlanLimits $limits): bool
    {
        $card = $this->card()->withoutGlobalScopes()->first();
        $board = $card?->board()->withoutGlobalScopes()->first();
        $client = $board?->client;

        return ! $this->isRevoked()
            && ! $this->isExpired()
            && $card !== null && ! $card->isArchived()
            && $board !== null && ! $board->isArchived()
            && $client !== null && ! $client->isSuspended() && ! $limits->isReadOnly($client);
    }
}
