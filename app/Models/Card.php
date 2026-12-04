<?php

namespace App\Models;

use App\Casts\SanitizedHtml;
use App\Enums\ActivityType;
use App\Enums\CardPriority;
use App\Jobs\SendCardFollowerDigest;
use App\Mail\CardCommentedMail;
use App\Mail\CardMovedMail;
use App\Models\Concerns\BelongsToClient;
use App\Models\Concerns\HasPosition;
use Carbon\CarbonInterface;
use Database\Factories\CardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Mail;

/**
 * One piece of work on a board (ADR-7). It sits in one swimlane at a time, ordered top to bottom by
 * position. board_id is stored too, so a move can be checked to stay on the same board.
 */
#[Fillable(['title', 'description', 'due_on'])]
class Card extends Model
{
    /** @use HasFactory<CardFactory> */
    use BelongsToClient, HasFactory, HasPosition, HasUuids;

    /**
     * Card IDs are random 8-digit numbers, unique across all cards (ADR-18).
     */
    public const NUMBER_MIN = 10000000;

    public const NUMBER_MAX = 99999999;

    /**
     * New cards start at Medium priority (ADR-20).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'priority' => 'medium',
    ];

    private const UUID_PATTERN = '/^[\da-f]{8}-[\da-f]{4}-[\da-f]{4}-[\da-f]{4}-[\da-f]{12}$/i';

    /**
     * A new card gets an unused Card ID. The unique index on cards.number stops a duplicate if two cards ever
     * draw the same number at the same moment.
     *
     * A new card, and a card moved to another swimlane, records when it entered that swimlane (ADR-32), unless the
     * time is given. Reordering within a swimlane leaves it alone.
     */
    protected static function booted(): void
    {
        static::creating(function (Card $card): void {
            $card->number ??= self::unusedNumber();
        });

        static::saving(function (Card $card): void {
            if ($card->isDirty('swimlane_id') && ! $card->isDirty('swimlane_entered_at')) {
                $card->swimlane_entered_at = $card->freshTimestamp();
            }
        });
    }

    public static function unusedNumber(): int
    {
        do {
            $number = random_int(self::NUMBER_MIN, self::NUMBER_MAX);
        } while (self::query()->withoutGlobalScopes()->where('number', $number)->exists());

        return $number;
    }

    /**
     * Card addresses use the Card ID (ADR-18).
     */
    public function getRouteKeyName(): string
    {
        return 'number';
    }

    /**
     * Find a card from its address: its Card ID, or its UUID so that older links (such as assignment emails)
     * still work. Anything else matches nothing. The query is already limited to the client's board or
     * cards by the route's scoped bindings.
     *
     * @param  Builder<self>|Relation<self, *, *>  $query
     * @return Builder<self>|Relation<self, *, *>
     */
    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        $value = (string) $value;

        if ($field !== null && ! str_ends_with($field, 'number')) {
            return parent::resolveRouteBindingQuery($query, $value, $field);
        }

        return match (true) {
            preg_match('/^\d{8}$/', $value) === 1 => $query->where($this->qualifyColumn('number'), (int) $value),
            preg_match(self::UUID_PATTERN, $value) === 1 => $query->where($this->qualifyColumn('id'), $value),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'priority' => CardPriority::class,
            'position' => 'integer',
            'due_on' => 'date',
            'description' => SanitizedHtml::class,
            'archived_at' => 'datetime',
            'swimlane_entered_at' => 'datetime',
            'follower_digest_since' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Board, $this>
     */
    public function board(): BelongsTo
    {
        return $this->belongsTo(Board::class);
    }

    /**
     * @return BelongsTo<Swimlane, $this>
     */
    public function swimlane(): BelongsTo
    {
        return $this->belongsTo(Swimlane::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * People assigned to the card (ADR-11).
     *
     * @return BelongsToMany<User, $this, CardAssignee>
     */
    public function assignees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'card_assignees')
            ->using(CardAssignee::class)
            ->withPivot('client_id')
            ->withTimestamps()
            ->orderBy('users.name');
    }

    /**
     * People who get emails about the card (ADR-26).
     *
     * @return BelongsToMany<User, $this, CardFollower>
     */
    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'card_followers')
            ->using(CardFollower::class)
            ->withPivot('client_id')
            ->withTimestamps()
            ->orderBy('users.name');
    }

    /**
     * Make someone a follower, unless they already are (ADR-26).
     */
    public function addFollower(User $user): void
    {
        $this->followers()->syncWithoutDetaching([$user->getKey() => ['client_id' => $this->client_id]]);
    }

    /**
     * Labels from the card's board (ADR-13).
     *
     * @return BelongsToMany<Label, $this, CardLabel>
     */
    public function labels(): BelongsToMany
    {
        return $this->belongsToMany(Label::class, 'card_label')
            ->using(CardLabel::class)
            ->withPivot('client_id')
            ->withTimestamps()
            ->orderBy('labels.name');
    }

    /**
     * The card's checklist, top to bottom (ADR-13).
     *
     * @return HasMany<ChecklistItem, $this>
     */
    public function checklistItems(): HasMany
    {
        return $this->hasMany(ChecklistItem::class)->orderBy('position');
    }

    /**
     * Files attached to the card (ADR-36), oldest first.
     *
     * @return HasMany<Attachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class)->orderBy('created_at');
    }

    /**
     * @return HasMany<CardComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(CardComment::class);
    }

    /**
     * Requests for a comment from someone outside the client (ADR-38), newest first.
     *
     * @return HasMany<CommentRequest, $this>
     */
    public function commentRequests(): HasMany
    {
        return $this->hasMany(CommentRequest::class)->latest();
    }

    /**
     * @return HasMany<CardActivity, $this>
     */
    public function activities(): HasMany
    {
        return $this->hasMany(CardActivity::class);
    }

    /**
     * Add an entry to the card's history (ADR-12). Call it inside the same transaction as the change.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordActivity(ActivityType $type, ?User $user, array $data = []): CardActivity
    {
        $activity = new CardActivity;
        $activity->forceFill([
            'client_id' => $this->client_id,
            'board_id' => $this->board_id,
            'card_id' => $this->getKey(),
            'user_id' => $user?->getKey(),
            'type' => $type,
            'data' => $data === [] ? null : $data,
        ])->save();

        $this->notifyFollowersOf($activity, $user);

        return $activity;
    }

    /**
     * Tell the card's followers about a change (ADR-26). A move to another swimlane and a comment are
     * emailed at once; a new card sends nothing; every other change joins the card's digest window, which
     * the first such change opens and SendCardFollowerDigest closes 15 minutes later. Nobody is emailed
     * about their own action, and only followers who can see the card's board are emailed (ADR-30). The emails and
     * the digest job wait for the transaction to commit.
     */
    private function notifyFollowersOf(CardActivity $activity, ?User $actor): void
    {
        if ($activity->type === ActivityType::Created) {
            return;
        }

        if ($activity->type === ActivityType::Moved || $activity->type === ActivityType::Commented) {
            $comment = $activity->type === ActivityType::Commented
                ? CardComment::query()->withoutGlobalScopes()->with('commentRequest')->find($activity->data['comment_id'] ?? null)
                : null;

            // The person who asked for an outside comment gets their own email about it (ADR-38), not this one too.
            $requesterId = $comment?->isFromOutside() ? $comment->commentRequest?->requested_by : null;

            $followers = $this->followers()->get()
                ->reject(fn (User $follower): bool => $actor !== null && $follower->is($actor))
                ->reject(fn (User $follower): bool => $requesterId !== null && $follower->getKey() === $requesterId)
                ->filter(fn (User $follower): bool => $this->board->isVisibleTo($follower));

            if ($followers->isEmpty()) {
                return;
            }

            // A fresh email for each follower: a queued mailable keeps every address it was sent to. An outside
            // comment (ADR-38) is shown as coming from the recipient's email address.
            $followers->each(fn (User $follower) => Mail::to($follower)->queue($comment === null
                ? new CardMovedMail($this, $actor, $activity->data['from'] ?? '?', $activity->data['to'] ?? '?')
                : new CardCommentedMail($this, $actor, (string) $comment->body, $comment->isFromOutside() ? $comment->authorName() : null)));

            return;
        }

        $opened = static::query()->withoutGlobalScopes()
            ->whereKey($this->getKey())
            ->whereNull('follower_digest_since')
            ->toBase()
            ->update(['follower_digest_since' => $activity->created_at]);

        if ($opened === 1) {
            $this->follower_digest_since = $activity->created_at;
            $this->syncOriginalAttribute('follower_digest_since');

            SendCardFollowerDigest::dispatch($this)
                ->delay(now()->addMinutes(SendCardFollowerDigest::WINDOW_MINUTES))
                ->afterCommit();
        }
    }

    /**
     * @return Builder<self>
     */
    public function positionSiblings(): Builder
    {
        return static::query()
            ->where('swimlane_id', $this->swimlane_id)
            ->whereNull('archived_at')
            ->when($this->exists, fn (Builder $query) => $query->whereKeyNot($this->getKey()));
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * Due before the given day: pass the viewer's local date (User::localToday, ADR-10).
     */
    public function isOverdue(CarbonInterface $today): bool
    {
        return $this->due_on !== null && $this->due_on->format('Y-m-d') < $today->format('Y-m-d');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /**
     * Cards in their board's Done swimlane (ADR-29): the Completed cards report (ADR-32).
     *
     * @param  Builder<self>  $query
     */
    public function scopeDone(Builder $query): void
    {
        $query->whereExists(fn ($boards) => $boards->selectRaw('1')
            ->from('boards')
            ->whereColumn('boards.id', $query->qualifyColumn('board_id'))
            ->whereColumn('boards.done_swimlane_id', $query->qualifyColumn('swimlane_id')));
    }

    /**
     * Cards that aren't in their board's Done swimlane (ADR-29). Cards on a board without one all count.
     *
     * @param  Builder<self>  $query
     */
    public function scopeNotDone(Builder $query): void
    {
        $query->whereNotExists(fn ($boards) => $boards->selectRaw('1')
            ->from('boards')
            ->whereColumn('boards.id', $query->qualifyColumn('board_id'))
            ->whereColumn('boards.done_swimlane_id', $query->qualifyColumn('swimlane_id')));
    }
}
