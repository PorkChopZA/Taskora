<?php

namespace App\Models;

use App\Casts\SanitizedHtml;
use App\Enums\ActivityType;
use App\Enums\CardPriority;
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
     */
    protected static function booted(): void
    {
        static::creating(function (Card $card): void {
            $card->number ??= self::unusedNumber();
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
     * @return HasMany<CardComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(CardComment::class);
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

        return $activity;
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
}
