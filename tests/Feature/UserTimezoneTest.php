<?php

namespace Tests\Feature;

use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Tests\TestCase;

/**
 * "Today" and times follow each user's time zone (ADR-10).
 */
class UserTimezoneTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Board $board;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->create();
        $this->board = Board::factory()->for($this->client)->create();
        Card::factory()->for(Swimlane::factory()->for($this->board))->create(['title' => 'Due on the 27th', 'due_on' => '2026-11-27']);
    }

    private function member(string $timezone): User
    {
        return Membership::factory()->for($this->client)->onBoards($this->board)->for(User::factory()->state(['timezone' => $timezone]))->create()->user;
    }

    public function test_a_card_due_yesterday_locally_is_overdue_even_while_it_is_still_that_day_in_utc(): void
    {
        // 23:30 UTC on the 27th is 01:30 on the 28th in Johannesburg.
        Date::setTestNow('2026-11-27 23:30:00');

        $this->actingAs($this->member('Africa/Johannesburg'))->get(route('client.boards.show', [$this->client, $this->board]))
            ->assertSee('(overdue)');
        $this->actingAs($this->member('UTC'))->get(route('client.boards.show', [$this->client, $this->board]))
            ->assertDontSee('(overdue)');
    }

    public function test_the_overview_counts_overdue_cards_by_the_users_local_date(): void
    {
        Date::setTestNow('2026-11-27 23:30:00');

        $this->actingAs($this->member('Africa/Johannesburg'))->get(route('client.home', $this->client))->assertSee('1 overdue');
        $this->actingAs($this->member('America/New_York'))->get(route('client.home', $this->client))->assertSee('0 overdue');
    }

    public function test_times_show_in_the_users_time_zone_without_a_utc_label(): void
    {
        Date::setTestNow('2026-11-27 10:00:00');
        $this->board->forceFill(['archived_at' => now()])->save();

        $this->actingAs($this->member('Africa/Johannesburg'))->get(route('client.boards.show', [$this->client, $this->board]))
            ->assertSee('datetime="2026-11-27T10:00:00+00:00"', false)
            ->assertSee('27 Nov 2026');

        $admin = User::factory()->platformAdmin()->create(['timezone' => 'Pacific/Auckland']);
        $suspended = Client::factory()->create(['suspended_at' => '2026-11-27 10:00:00']);

        $this->actingAs($admin)->get(route('admin.clients.edit', $suspended))
            ->assertSee('27 Nov 2026, 23:00')
            ->assertDontSee('UTC.');
    }

    public function test_local_today_is_the_users_own_date(): void
    {
        Date::setTestNow('2026-11-27 23:30:00');

        $this->assertSame('2026-11-28', User::factory()->make(['timezone' => 'Africa/Johannesburg'])->localToday()->toDateString());
        $this->assertSame('2026-11-27', User::factory()->make(['timezone' => 'UTC'])->localToday()->toDateString());
        $this->assertSame('2026-11-27', User::factory()->make(['timezone' => 'America/New_York'])->localToday()->toDateString());
    }
}
