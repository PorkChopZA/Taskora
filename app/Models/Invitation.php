<?php

namespace App\Models;

use App\Enums\Role;
use App\Mail\InvitationMail;
use Database\Factories\InvitationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * An emailed invitation to join a client (ADR-6), with the boards the new member will have access to (ADR-30).
 * The plain token only ever exists in the emailed link; the table stores its SHA-256 hash.
 */
class Invitation extends Model
{
    /** @use HasFactory<InvitationFactory> */
    use HasFactory, HasUuids;

    public const EXPIRES_AFTER_DAYS = 7;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => Role::class,
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * Create an invitation, revoke any earlier open one for the same email in this client, and email the
     * link. Returns the plain token, which is not stored. Only the client's own boards are kept from $boardIds.
     *
     * @param  list<string>  $boardIds
     */
    public static function send(Client $client, string $email, Role $role, User $invitedBy, array $boardIds = []): string
    {
        $email = mb_strtolower(trim($email));
        $token = bin2hex(random_bytes(32));

        DB::transaction(function () use ($client, $email, $role, $invitedBy, $boardIds, $token): void {
            static::query()->whereBelongsTo($client)->where('email', $email)->open()->update(['revoked_at' => now()]);

            $invitation = new static;
            $invitation->forceFill([
                'client_id' => $client->getKey(),
                'email' => $email,
                'role' => $role,
                'token_hash' => static::hashToken($token),
                'invited_by' => $invitedBy->getKey(),
                'expires_at' => now()->addDays(static::EXPIRES_AFTER_DAYS),
            ])->save();

            $invitation->boards()->attach(
                $client->boards()->whereIn('id', $boardIds)->pluck('id')->mapWithKeys(fn (string $boardId): array => [$boardId => ['client_id' => $client->getKey()]])->all(),
            );

            Mail::to($email)->send(new InvitationMail($invitation, $token));
        });

        return $token;
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function findByToken(string $token): ?self
    {
        return static::query()->where('token_hash', static::hashToken($token))->first();
    }

    /**
     * Invitations that can still be accepted: not accepted, not revoked and not expired.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    public function isOpen(): bool
    {
        return $this->accepted_at === null && $this->revoked_at === null && $this->expires_at->isFuture();
    }

    public function isFor(User $user): bool
    {
        return mb_strtolower($user->email) === $this->email;
    }

    /**
     * Add the user to the client with the invited role and mark the invitation used. Someone who is already
     * a member keeps their membership; an Admin invitation promotes a Member. They get access to the invitation's
     * boards (ADR-30). Returns null when the invitation stopped being usable (accepted, revoked or expired) before this call got its lock.
     */
    public function accept(User $user): ?Membership
    {
        return DB::transaction(function () use ($user): ?Membership {
            $locked = static::query()->whereKey($this->getKey())->lockForUpdate()->first();

            if ($locked === null || ! $locked->isOpen()) {
                return null;
            }

            $locked->forceFill(['accepted_at' => now()])->save();
            $this->setRawAttributes($locked->getAttributes(), true);

            $membership = Membership::query()
                ->where('client_id', $this->client_id)
                ->where('user_id', $user->getKey())
                ->lockForUpdate()
                ->first()
                ?? (new Membership)->forceFill(['client_id' => $this->client_id, 'user_id' => $user->getKey()]);

            if (! $membership->exists || $this->role === Role::Admin) {
                $membership->role = $this->role;
                $membership->save();
            }

            $this->boards()->get()->each(fn (Board $board) => $board->addMember($user));

            return $membership;
        });
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * The boards the invited person gets access to on accepting (ADR-30), by name.
     *
     * @return BelongsToMany<Board, $this>
     */
    public function boards(): BelongsToMany
    {
        return $this->belongsToMany(Board::class, 'board_invitation')
            ->withPivot('client_id')
            ->orderBy('boards.name');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }
}
