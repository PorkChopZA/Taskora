<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClient;
use App\Models\Concerns\HasPosition;
use Database\Factories\ChecklistItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One step on a card's checklist (ADR-13), ordered top to bottom by position (ADR-7).
 */
#[Fillable(['body'])]
class ChecklistItem extends Model
{
    /** @use HasFactory<ChecklistItemFactory> */
    use BelongsToClient, HasFactory, HasPosition, HasUuids;

    public const MAX_LENGTH = 300;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Card, $this>
     */
    public function card(): BelongsTo
    {
        return $this->belongsTo(Card::class);
    }

    /**
     * @return Builder<self>
     */
    public function positionSiblings(): Builder
    {
        return static::query()
            ->where('card_id', $this->card_id)
            ->when($this->exists, fn (Builder $query) => $query->whereKeyNot($this->getKey()));
    }

    public function isCompleted(): bool
    {
        return $this->completed_at !== null;
    }
}
