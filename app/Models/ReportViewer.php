<?php

namespace App\Models;

use App\Enums\Report;
use App\Models\Concerns\BelongsToClient;
use Illuminate\Database\Eloquent\Model;

/**
 * A member who may open one of the client's reports (ADR-32). Client administrators open every report without
 * being listed here. The key is (client_id, user_id, report), so rows are written and removed through queries.
 */
class ReportViewer extends Model
{
    use BelongsToClient;

    protected $table = 'report_viewers';

    public $incrementing = false;

    protected $primaryKey = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'report' => Report::class,
        ];
    }
}
