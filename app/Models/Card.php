<?php

namespace App\Models;

use App\Casts\SanitizedHtml;
use App\Enums\ActivityType;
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
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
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
