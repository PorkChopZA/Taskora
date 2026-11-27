<?php

namespace App\Models;

use App\Enums\LabelColour;
use App\Models\Concerns\BelongsToClient;
use Database\Factories\LabelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A board's label (ADR-13). Cards can only carry labels from their own board.
 */
#[Fillable(['name', 'colour'])]
class Label extends Model
{
    /** @use HasFactory<LabelFactory> */
    use BelongsToClient, HasFactory, HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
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
}
