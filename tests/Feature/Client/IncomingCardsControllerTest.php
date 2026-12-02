<?php

namespace Tests\Feature\Client;

use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Swimlane;
use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Tests\TestCase;

class IncomingCardsControllerTest extends TestCase
{
    use RefreshDatabase;

    private Membership $membership;

    private Client $client;

    private Swimlane $swimlane;

    protected function setUp(): void
    {
        parent::setUp();

        // 12:30 on 29 November for a viewer in Johannesburg (UTC+2).
        Date::setTestNow('2026-11-29 10:30:00');
        $this->membership = Membership::factory()->admin()->create();
        $this->membership->user->update(['timezone' => 'Africa/Johannesburg']);
        $this->client = $this->membership->client;
        $this->swimlane = Swimlane::factory()->for(Board::factory()->for($this->client)->state(['name' => 'Sales']))->create();
    }

    /**
     * @param  array<string, string>  $query
     */
    private function chart(array $query = [], ?User $user = null): HTMLDocument
    {
        $response = $this->actingAs($user ?? $this->membership->user)
            ->get(route('client.incoming-cards', ['client' => $this->client, ...$query]))
            ->assertOk();

        return HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
    }

    /**
     * Each point's tooltip label and count, from the chart's screen reader table.
     *
     * @return array<string, int>
     */
    private function counts(HTMLDocument $chart): array
    {
        $counts = [];

        foreach ($chart->querySelectorAll('table tbody tr') as $row) {
            $counts[trim($row->querySelector('th')->textContent)] = (int) $row->querySelector('td')->textContent;
        }

        return $counts;
    }

    private function total(HTMLDocument $chart): int
    {
        return (int) $chart->querySelector('[data-incoming-total]')->textContent;
    }

    private function cardCreatedAt(string $createdAt, ?Swimlane $swimlane = null): Card
    {
        return Card::factory()->for($swimlane ?? $this->swimlane)->create(['created_at' => $createdAt]);
    }

    public function test_last_24_hours_counts_new_cards_by_the_hour_in_the_viewers_time_zone(): void
    {
        $this->cardCreatedAt('2026-11-29 10:05:00');
        $this->cardCreatedAt('2026-11-29 10:20:00');
        $this->cardCreatedAt('2026-11-29 07:59:00');
        $this->cardCreatedAt('2026-11-28 11:00:00');
        $this->cardCreatedAt('2026-11-28 10:59:00');
        Card::factory()->for($this->swimlane)->archived()->create(['created_at' => '2026-11-29 09:00:00']);

        $chart = $this->chart();
        $counts = $this->counts($chart);

        $this->assertCount(24, $counts);
        $this->assertSame(2, $counts['29 Nov, 12 PM']);
        $this->assertSame(1, $counts['29 Nov, 9 AM']);
        $this->assertSame(1, $counts['29 Nov, 11 AM']);
        $this->assertSame(1, $counts['28 Nov, 1 PM']);
        $this->assertSame(5, $this->total($chart));
        $this->assertStringContainsString('28 November — 29 November', $chart->querySelector('form')->textContent);
    }

    public function test_7_and_30_days_count_by_the_day(): void
    {
        $this->cardCreatedAt('2026-11-29 08:00:00');
        // 00:30 on Tuesday and on Monday in Johannesburg; 23:00 on Sunday 22 November is before the 7 days.
        $this->cardCreatedAt('2026-11-23 22:30:00');
        $this->cardCreatedAt('2026-11-22 22:30:00');
        $this->cardCreatedAt('2026-11-22 21:00:00');
        $this->cardCreatedAt('2026-10-31 09:00:00');
        $this->cardCreatedAt('2026-10-30 21:59:00');

        $week = $this->counts($this->chart(['range' => '7d']));
        $month = $this->chart(['range' => '30d']);

        $this->assertCount(7, $week);
        $this->assertSame(1, $week['Sun 29 Nov']);
        $this->assertSame(1, $week['Tue 24 Nov']);
        $this->assertSame(1, $week['Mon 23 Nov']);
        $this->assertSame(3, array_sum($week));
        $this->assertCount(30, $this->counts($month));
        $this->assertSame(1, $this->counts($month)['Sat 31 Oct']);
        $this->assertSame(5, $this->total($month));
    }

    public function test_unknown_filters_fall_back_to_the_defaults(): void
    {
        $chart = $this->chart(['range' => '1y', 'scope' => 'everyone', 'board' => 'not-a-board']);

        $this->assertCount(24, $this->counts($chart));
        $this->assertTrue($chart->querySelector('input[name="range"][value="24h"]')->hasAttribute('checked'));
        $this->assertTrue($chart->querySelector('input[name="scope"][value="all"]')->hasAttribute('checked'));
    }

    public function test_board_filter_counts_only_that_board_and_ignores_boards_of_other_clients(): void
    {
        $support = Swimlane::factory()->for(Board::factory()->for($this->client))->create();
        $this->cardCreatedAt('2026-11-29 09:00:00');
        $this->cardCreatedAt('2026-11-29 09:00:00', $support);
        $otherBoard = Board::factory()->create();
        $this->cardCreatedAt('2026-11-29 09:00:00', Swimlane::factory()->for($otherBoard)->create());

        $this->assertSame(2, $this->total($this->chart()));
        $this->assertSame(1, $this->total($this->chart(['board' => $support->board_id])));
        $this->assertSame(2, $this->total($this->chart(['board' => $otherBoard->id])));
    }

    public function test_archived_boards_are_left_out(): void
    {
        $archived = Swimlane::factory()->for(Board::factory()->for($this->client)->state(['archived_at' => now()]))->create();
        $this->cardCreatedAt('2026-11-29 09:00:00', $archived);
        $this->cardCreatedAt('2026-11-29 09:00:00');

        $chart = $this->chart();

        $this->assertSame(1, $this->total($chart));
        $this->assertCount(2, $chart->querySelectorAll('select[name="board"] option'));
    }

    public function test_assigned_to_me_counts_cards_when_they_were_assigned_to_me(): void
    {
        $user = $this->membership->user;
        $oldCard = $this->cardCreatedAt('2026-11-01 09:00:00');
        $newCard = $this->cardCreatedAt('2026-11-29 09:00:00');
        $someoneElses = $this->cardCreatedAt('2026-11-29 09:00:00');
        $oldCard->assignees()->attach($user->id, ['client_id' => $this->client->id, 'created_at' => '2026-11-29 08:00:00']);
        $newCard->assignees()->attach($user->id, ['client_id' => $this->client->id, 'created_at' => '2026-11-20 08:00:00']);
        $someoneElses->assignees()->attach(Membership::factory()->for($this->client)->create()->user_id, ['client_id' => $this->client->id]);

        $chart = $this->chart(['scope' => 'mine']);

        $this->assertSame(1, $this->total($chart));
        $this->assertSame(1, $this->counts($chart)['29 Nov, 10 AM']);
        $this->assertSame(2, $this->total($this->chart(['scope' => 'all'])));
        $this->assertSame(2, $this->total($this->chart(['scope' => 'mine', 'range' => '30d'])));
    }

    public function test_non_members_get_not_found(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('client.incoming-cards', $this->client))
            ->assertNotFound();
    }

    public function test_overview_shows_the_chart_with_the_filters_from_the_address(): void
    {
        $this->cardCreatedAt('2026-11-29 09:00:00');

        $response = $this->actingAs($this->membership->user)
            ->get(route('client.home', ['client' => $this->client, 'range' => '7d', 'board' => $this->swimlane->board_id]))
            ->assertOk();
        $page = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);

        $this->assertNotNull($page->querySelector('[data-incoming-cards] form[action="'.route('client.home', $this->client).'"]'));
        $this->assertTrue($page->querySelector('input[name="range"][value="7d"]')->hasAttribute('checked'));
        $this->assertTrue($page->querySelector('#incoming-board option[value="'.$this->swimlane->board_id.'"]')->hasAttribute('selected'));
        $this->assertSame(1, $this->total($page));
    }
}
