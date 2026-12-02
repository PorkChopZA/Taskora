<?php

namespace App\Jobs;

use App\Enums\ActivityType;
use App\Mail\CardChangesDigestMail;
use App\Models\Card;
use App\Models\CardActivity;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Closes a card's digest window and emails each follower one list of the changes made in it (ADR-26).
 * Card::recordActivity queues this job, delayed by WINDOW_MINUTES, when a change opens the window. Moves,
 * comments and new cards have their own emails and are left out. A follower's own changes are left out
 * of their list, and someone left with nothing gets no email. Followers who can no longer see the card's board get
 * nothing (ADR-30).
 */
class SendCardFollowerDigest implements ShouldQueue
{
    use Queueable;

    public const WINDOW_MINUTES = 15;

    /**
     * A card deleted while the job waited has nothing to report.
     */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public Card $card) {}

    public function handle(): void
    {
        [$since, $until] = $this->closeWindow();

        if ($since === null) {
            return;
        }

        $activities = CardActivity::query()
            ->withoutGlobalScopes()
            ->where('card_id', $this->card->getKey())
            ->whereNotIn('type', [ActivityType::Created, ActivityType::Moved, ActivityType::Commented])
            ->whereBetween('created_at', [$since, $until])
            ->with('user')
            ->orderBy('created_at')
            ->get();

        if ($activities->isEmpty()) {
            return;
        }

        $board = $this->card->board;

        $this->card->followers()->get()->filter(fn (User $follower): bool => $board->isVisibleTo($follower))->each(function (User $follower) use ($activities): void {
            $changes = $activities
                ->reject(fn (CardActivity $activity): bool => $activity->user_id === $follower->getKey())
                ->map(fn (CardActivity $activity): array => [
                    'who' => $activity->user?->name ?? 'Someone',
                    'what' => $activity->description(),
                    'at' => $follower->localTime($activity->created_at)->format('j M Y, H:i'),
                ])
                ->values()
                ->all();

            if ($changes !== []) {
                Mail::to($follower)->queue(new CardChangesDigestMail($this->card, $changes));
            }
        });
    }

    /**
     * Clear the window under a lock, so a change recorded meanwhile opens a new window instead of being lost.
     *
     * @return array{0: CarbonInterface|null, 1: CarbonInterface}
     */
    private function closeWindow(): array
    {
        return DB::transaction(function (): array {
            $card = Card::query()->withoutGlobalScopes()->whereKey($this->card->getKey())->lockForUpdate()->first();
            $until = now();

            if ($card?->follower_digest_since === null) {
                return [null, $until];
            }

            Card::query()->withoutGlobalScopes()->whereKey($card->getKey())->toBase()->update(['follower_digest_since' => null]);

            return [$card->follower_digest_since, $until];
        });
    }
}
