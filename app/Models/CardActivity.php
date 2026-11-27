<?php

namespace App\Models;

use App\Enums\ActivityType;
use App\Models\Concerns\BelongsToClient;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One entry in a card's history (ADR-12). Append-only: entries can't be changed or deleted in code. They go
 * when their card, board or client is deleted from the database.
 */
class CardActivity extends Model
{
    use BelongsToClient, HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'card_activities';

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Card activity is append-only.'));
        static::deleting(fn () => throw new LogicException('Card activity is append-only.'));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ActivityType::class,
            'data' => 'array',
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
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function description(): string
    {
        return $this->type->describe($this->data ?? []);
    }
}
