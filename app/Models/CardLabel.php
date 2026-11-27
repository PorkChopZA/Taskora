<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClient;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * A label on a card (ADR-13).
 */
class CardLabel extends Pivot
{
    use BelongsToClient;

    protected $table = 'card_label';
}
