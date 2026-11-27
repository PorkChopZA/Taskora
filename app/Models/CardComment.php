<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClient;
use Database\Factories\CardCommentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A plain-text comment on a card (ADR-12). Authors edit and delete their own; client administrators and
 * platform administrators delete any (plan Q8). Bodies are escaped when shown.
 */
#[Fillable(['body'])]
class CardComment extends Model
{
    /** @use HasFactory<CardCommentFactory> */
    use BelongsToClient, HasFactory, HasUuids, SoftDeletes;

    public const MAX_LENGTH = 5000;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'edited_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
