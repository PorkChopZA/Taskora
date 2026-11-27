<?php

namespace App\Models\Concerns;

use App\Models\Client;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For every client-owned model (ADR-5). While a client page is being handled, queries only see the
 * current client's rows and new rows get its client_id. This is a safety net: controllers still go
 * through the client's relations and policies.
 *
 * @mixin Model
 */
trait BelongsToClient
{
    public static function bootBelongsToClient(): void
    {
        static::addGlobalScope('client', function (Builder $query): void {
            $client = Client::current();

            if ($client !== null) {
                $query->where($query->qualifyColumn('client_id'), $client->getKey());
            }
        });

        static::creating(function (Model $model): void {
            $client = Client::current();

            if ($model->getAttribute('client_id') === null && $client !== null) {
                $model->setAttribute('client_id', $client->getKey());
            }
        });
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
