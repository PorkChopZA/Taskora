<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\MembershipFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user's place in one client, with a role (ADR-6).
 */
#[Fillable(['role'])]
class Membership extends Model
{
    /** @use HasFactory<MembershipFactory> */
    use HasFactory, HasUuids;

    /**
     * Leaving a client, or being removed from it, unassigns you from its cards (ADR-11), unfollows them
     * (ADR-26), ends your administration of its boards (ADR-17), your access to them (ADR-30) and to its
     * reports (ADR-32).
     */
    protected static function booted(): void
    {
        static::deleted(function (Membership $membership): void {
            CardAssignee::query()
                ->withoutGlobalScopes()
                ->where('client_id', $membership->client_id)
                ->where('user_id', $membership->user_id)
                ->delete();

            CardFollower::query()
                ->withoutGlobalScopes()
                ->where('client_id', $membership->client_id)
                ->where('user_id', $membership->user_id)
                ->delete();

            BoardAdmin::query()
                ->withoutGlobalScopes()
                ->where('client_id', $membership->client_id)
                ->where('user_id', $membership->user_id)
                ->delete();

            BoardMember::query()
                ->withoutGlobalScopes()
                ->where('client_id', $membership->client_id)
                ->where('user_id', $membership->user_id)
                ->delete();

            ReportViewer::query()
                ->withoutGlobalScopes()
                ->where('client_id', $membership->client_id)
                ->where('user_id', $membership->user_id)
                ->delete();
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => Role::class,
            'kept_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }
}
