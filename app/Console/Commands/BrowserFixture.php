<?php

namespace App\Console\Commands;

use App\Billing\Subscriptions;
use App\Enums\Role;
use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Throwaway data for the browser check in tests/Browser (ADR-14): a client on the Team plan, one member and a
 * board with cards. "create" prints KEY=value lines for tests/Browser/run.sh; "delete" removes everything again.
 * Refuses to run outside the local and testing environments.
 */
#[Signature('i2wt:browser-fixture {action : create or delete} {--slug= : The fixture client slug to delete}')]
#[Description('Create or delete throwaway data for the browser check in tests/Browser')]
class BrowserFixture extends Command
{
    public const SLUG_PREFIX = 'browser-check-';

    public const EMAIL_DOMAIN = '@browser-check.test';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('The browser fixture only runs in the local or testing environment.');

            return self::FAILURE;
        }

        return match ($this->argument('action')) {
            'create' => $this->create(),
            'delete' => $this->delete((string) $this->option('slug')),
            default => $this->invalidAction(),
        };
    }

    private function create(): int
    {
        $suffix = Str::lower(Str::random(8));
        $password = Str::password(24, symbols: false);

        [$client, $board, $user] = DB::transaction(function () use ($suffix, $password): array {
            $client = (new Client(['name' => 'Browser check '.$suffix, 'slug' => self::SLUG_PREFIX.$suffix]));
            $client->save();

            // A client administrator must have two-factor sign-in (ADR-37); the browser check makes its codes.
            $user = new User(['name' => 'Browser Check', 'email' => self::SLUG_PREFIX.$suffix.self::EMAIL_DOMAIN, 'password' => $password]);
            $user->forceFill(['two_factor_secret' => app(Google2FA::class)->generateSecretKey(32), 'two_factor_confirmed_at' => now()]);
            $user->save();

            (new Membership(['role' => Role::Admin]))->forceFill(['client_id' => $client->id, 'user_id' => $user->id])->save();

            $board = (new Board(['name' => 'Browser check board']))->forceFill(['client_id' => $client->id, 'created_by' => $user->id]);
            $board->save();

            foreach (Swimlane::DEFAULT_NAMES as $index => $name) {
                $swimlane = (new Swimlane(['name' => $name]))->forceFill([
                    'client_id' => $client->id,
                    'board_id' => $board->id,
                    'position' => ($index + 1) * Swimlane::POSITION_GAP,
                ]);
                $swimlane->save();

                if ($index === 0) {
                    foreach (['First card', 'Second card', 'Third card'] as $cardIndex => $title) {
                        (new Card(['title' => $title]))->forceFill([
                            'client_id' => $client->id,
                            'board_id' => $board->id,
                            'swimlane_id' => $swimlane->id,
                            'position' => ($cardIndex + 1) * Card::POSITION_GAP,
                            'created_by' => $user->id,
                        ])->save();
                    }
                }
            }

            return [$client, $board, $user];
        });

        // The Team plan, set by hand, so plan-gated pages such as the Calendar open (ADR-33).
        app(Subscriptions::class)->setManually($client, Plan::query()->where('code', 'team')->sole(), 3, $user);

        $this->line('SLUG='.$client->slug);
        $this->line('EMAIL='.$user->email);
        $this->line('PASSWORD='.$password);
        $this->line('TWO_FACTOR_SECRET='.$user->two_factor_secret);
        $this->line('BOARD_URL='.route('client.boards.show', ['client' => $client, 'board' => $board]));

        return self::SUCCESS;
    }

    private function delete(string $slug): int
    {
        if (! str_starts_with($slug, self::SLUG_PREFIX)) {
            $this->error('Only browser-check clients can be deleted with this command.');

            return self::FAILURE;
        }

        $client = Client::withTrashed()->where('slug', $slug)->first();

        if ($client === null) {
            $this->info("Nothing to delete for {$slug}.");

            return self::SUCCESS;
        }

        DB::transaction(function () use ($client): void {
            $userIds = $client->memberships()->pluck('user_id');
            $client->forceDelete();
            User::query()->whereIn('id', $userIds)->where('email', 'like', '%'.self::EMAIL_DOMAIN)->delete();
        });

        $this->info("Deleted {$slug} and its data.");

        return self::SUCCESS;
    }

    private function invalidAction(): int
    {
        $this->error('The action must be create or delete.');

        return self::FAILURE;
    }
}
