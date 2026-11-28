<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClient;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * A member who administers one board (ADR-17).
 */
class BoardAdmin extends Pivot
{
    use BelongsToClient;

    protected $table = 'board_admins';
}
