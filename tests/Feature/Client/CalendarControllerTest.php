<?php

namespace Tests\Feature\Client;

use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\Swimlane;
use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CalendarControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Board $board;

    private Swimlane $swimlane;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        Date::setTestNow('2026-11-27 10:00:00');
        $this->client = Client::factory()->onPlan(Plan::TEAM)->create(['name' => 'Acme Design']);
        $this->board = Board::factory()->for($this->client)->create(['name' => 'Website']);
        $this->swimlane = Swimlane::factory()->for($this->board)->create(['name' => 'Doing']);
        $this->member = Membership::factory()->for($this->client)->admin()->create()->user;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function assignedCard(array $attributes, ?User $to = null, ?Swimlane $swimlane = null): Card
    {
        $card = Card::factory()->for($swimlane ?? $this->swimlane)->create($attributes);
        $card->assignees()->attach(($to ?? $this->member)->id, ['client_id' => $card->client_id]);

        return $card;
    }

    /**
     * @param  array<string, string>  $query
     */
    private function calendar(array $query = []): TestResponse
    {
        return $this->actingAs($this->member)->get(route('client.calendar', [$this->client] + $query))->assertOk();
    }

    /**
     * The titles of the cards in one day's cell, without the screen-reader "(overdue)" note.
     *
     * @return list<string>
     */
    private function titlesOn(TestResponse $response, string $date): array
    {
        $cell = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR)->querySelector('[data-calendar-day="'.$date.'"]');
        $this->assertNotNull($cell, "No calendar cell for {$date}.");

        return array_map(fn ($link): string => trim(str_replace('(overdue)', '', $link->textContent)), iterator_to_array($cell->querySelectorAll('a[data-card-id]')));
    }

    public function test_the_calendar_shows_my_cards_on_their_due_dates_this_month(): void
    {
        $this->assignedCard(['title' => 'Write brief', 'due_on' => '2026-11-30']);
        $this->assignedCard(['title' => 'Approve logo', 'due_on' => '2026-11-30']);
        $this->assignedCard(['title' => 'Kick-off', 'due_on' => '2026-11-02']);
        $this->assignedCard(['title' => 'Someone elses', 'due_on' => '2026-11-30'], Membership::factory()->for($this->client)->onBoards($this->board)->create()->user);
        Card::factory()->for($this->swimlane)->create(['title' => 'Unassigned', 'due_on' => '2026-11-30']);

        $response = $this->calendar()->assertSee('November 2026');

        $this->assertSame(['Approve logo', 'Write brief'], $this->titlesOn($response, '2026-11-30'));
        $this->assertSame(['Kick-off'], $this->titlesOn($response, '2026-11-02'));
        $response->assertDontSee('Someone elses')->assertDontSee('Unassigned');
    }

    public function test_cards_in_the_boards_done_swimlane_are_left_out(): void
    {
        $done = Swimlane::factory()->for($this->board)->create(['name' => 'Done']);
        $this->board->forceFill(['done_swimlane_id' => $done->id])->save();
        $this->assignedCard(['title' => 'Still open', 'due_on' => '2026-11-12']);
        $this->assignedCard(['title' => 'Already finished', 'due_on' => '2026-11-12'], swimlane: $done);
        $this->assignedCard(['title' => 'Finished without a date'], swimlane: $done);

        $response = $this->calendar();

        $this->assertSame(['Still open'], $this->titlesOn($response, '2026-11-12'));
        $response->assertDontSee('Finished without a date');
    }

    public function test_weeks_start_on_monday_and_include_the_days_around_the_month(): void
    {
        $this->assignedCard(['title' => 'Early December', 'due_on' => '2026-12-03']);
        $this->assignedCard(['title' => 'Mid December', 'due_on' => '2026-12-15']);

        $response = $this->calendar();
        $page = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
        $days = array_map(fn ($cell): string => $cell->getAttribute('data-calendar-day'), iterator_to_array($page->querySelectorAll('[data-calendar-day]')));

        $this->assertSame('2026-10-26', $days[0]);
        $this->assertSame('2026-12-06', end($days));
        $this->assertCount(42, $days);
        $this->assertSame(['Early December'], $this->titlesOn($response, '2026-12-03'));
        $response->assertDontSee('Mid December');
    }

    public function test_today_is_marked_in_my_own_time_zone(): void
    {
        Date::setTestNow('2026-11-30 23:30:00');
        $this->member->forceFill(['timezone' => 'Africa/Johannesburg'])->save();

        $page = HTMLDocument::createFromString($this->calendar()->getContent(), LIBXML_NOERROR);

        $this->assertSame('2026-12-01', $page->querySelector('[aria-current="date"]')->getAttribute('data-calendar-day'));
        $this->assertSame('December 2026', trim($page->querySelector('[data-calendar-month]')->textContent));
    }

    public function test_other_months_are_reached_by_the_month_parameter_and_bad_values_fall_back_to_this_month(): void
    {
        $this->assignedCard(['title' => 'In March', 'due_on' => '2027-03-10']);

        $this->calendar(['month' => '2027-03'])
            ->assertSee('March 2027')
            ->assertSee('In March')
            ->assertSee(route('client.calendar', [$this->client, 'month' => '2027-02']), false)
            ->assertSee(route('client.calendar', [$this->client, 'month' => '2027-04']), false)
            ->assertSee('Today');

        foreach (['2027-13', 'march', '1900-01', '2027-3'] as $bad) {
            $this->calendar(['month' => $bad])->assertSee('November 2026')->assertDontSee('In March');
        }
    }

    public function test_the_board_filter_shows_only_that_boards_cards_and_is_kept_when_changing_month(): void
    {
        $other = Board::factory()->for($this->client)->create(['name' => 'Annual report']);
        $this->assignedCard(['title' => 'Website task', 'due_on' => '2026-11-20']);
        $this->assignedCard(['title' => 'Report task', 'due_on' => '2026-11-20'], swimlane: Swimlane::factory()->for($other)->create());

        $all = $this->calendar();
        $this->assertSame(['Report task', 'Website task'], $this->titlesOn($all, '2026-11-20'));
        $all->assertSeeInOrder(['All boards', 'Annual report', 'Website']);

        $filtered = $this->calendar(['board' => $other->id]);
        $this->assertSame(['Report task'], $this->titlesOn($filtered, '2026-11-20'));
        $filtered->assertSee('<option value="'.$other->id.'" selected>', false)
            ->assertSee(route('client.calendar', [$this->client, 'month' => '2026-12', 'board' => $other->id]));
    }

    public function test_a_board_from_another_client_in_the_filter_is_ignored(): void
    {
        $this->assignedCard(['title' => 'Website task', 'due_on' => '2026-11-20']);

        $response = $this->calendar(['board' => Board::factory()->create()->id]);

        $this->assertSame(['Website task'], $this->titlesOn($response, '2026-11-20'));
    }

    public function test_archived_cards_and_cards_on_archived_boards_or_swimlanes_are_left_out(): void
    {
        $this->assignedCard(['title' => 'Archived card', 'due_on' => '2026-11-20', 'archived_at' => now()]);
        $this->assignedCard(['title' => 'On archived swimlane', 'due_on' => '2026-11-20'], swimlane: Swimlane::factory()->for($this->board)->archived()->create());
        $this->assignedCard(['title' => 'On archived board', 'due_on' => '2026-11-20'], swimlane: Swimlane::factory()->for(Board::factory()->for($this->client)->archived())->create());
        $this->assignedCard(['title' => 'Still here', 'due_on' => '2026-11-20']);

        $this->assertSame(['Still here'], $this->titlesOn($this->calendar(), '2026-11-20'));
    }

    public function test_cards_without_a_due_date_are_listed_below_and_overdue_cards_are_marked(): void
    {
        $this->assignedCard(['title' => 'Someday', 'due_on' => null]);
        $this->assignedCard(['title' => 'Late one', 'due_on' => '2026-11-20']);

        $this->calendar()
            ->assertSee('No due date (1)')
            ->assertSee('Someday')
            ->assertSee('Late one<span class="sr-only"> (overdue)</span>', false);
    }

    public function test_cards_open_in_the_card_drawer_and_the_sidebar_links_here(): void
    {
        $card = $this->assignedCard(['title' => 'Write brief', 'due_on' => '2026-11-30']);

        $this->calendar()
            ->assertSee('data-card-id="'.$card->number.'"', false)
            ->assertSee(route('client.boards.cards.show', [$this->client, $this->board, $card]), false)
            ->assertSee('href="'.route('client.calendar', $this->client).'"', false);
    }
}
