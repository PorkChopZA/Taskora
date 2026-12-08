<?php

namespace App\Models;

use App\Enums\LabelColour;
use App\Models\Concerns\BelongsToClient;
use App\Models\Concerns\HasPosition;
use Database\Factories\SwimlaneFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A column on a board, like a Trello list (ADR-7, plan Q1). Ordered left to right by position. Its header can
 * have one of the label colours, set in Board settings; null is the plain header.
 */
#[Fillable(['name', 'colour'])]
class Swimlane extends Model
{
    /** @use HasFactory<SwimlaneFactory> */
    use BelongsToClient, HasFactory, HasPosition, HasUuids;

    /**
     * Swimlanes every new board starts with.
     *
     * @var list<string>
     */
    public const DEFAULT_NAMES = ['To do', 'Doing', 'Done'];

    /**
     * The default swimlane a new board uses as its Done swimlane (ADR-29).
     */
    public const DEFAULT_DONE_NAME = 'Done';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'archived_at' => 'datetime',
            'colour' => LabelColour::class,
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
     * @return HasMany<Card, $this>
     */
    public function cards(): HasMany
    {
        return $this->hasMany(Card::class);
    }

    /**
     * @return Builder<self>
     */
    public function positionSiblings(): Builder
    {
        return static::query()
            ->where('board_id', $this->board_id)
            ->whereNull('archived_at')
            ->when($this->exists, fn (Builder $query) => $query->whereKeyNot($this->getKey()));
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }
}
