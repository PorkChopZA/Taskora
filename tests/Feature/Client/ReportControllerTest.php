<?php

namespace Tests\Feature\Client;

use App\Enums\Report;
use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use App\Models\Membership;
use App\Models\ReportViewer;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Tests\TestCase;

/**
 * The Completed cards and Open cards reports (ADR-32).
 */
class ReportControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Board $board;

    private Swimlane $todo;

    private Swimlane $doing;

    private Swimlane $done;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        // 12:00 in Johannesburg, every user's default time zone.
        Date::setTestNow('2026-12-03 10:00:00');
        $this->client = Client::factory()->create(['name' => 'Acme Design']);
        $this->board = Board::factory()->for($this->client)->create(['name' => 'Website']);
        $this->todo = Swimlane::factory()->for($this->board)->create(['name' => 'To do', 'position' => 1024]);
        $this->doing = Swimlane::factory()->for($this->board)->create(['name' => 'Doing', 'position' => 2048]);
        $this->done = Swimlane::factory()->for($this->board)->create(['name' => 'Done', 'position' => 3072]);
        $this->board->forceFill(['done_swimlane_id' => $this->done->id])->save();
        $this->admin = Membership::factory()->for($this->client)->admin()->create()->user;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function card(Swimlane $swimlane, string $title, string $created, string $entered, array $attributes = []): Card
    {
        return Card::factory()->for($swimlane)->create([
            'title' => $title,
            'created_at' => $created,
            'swimlane_entered_at' => $entered,
            ...$attributes,
        ]);
    }

    private function memberWith(Report ...$reports): User
    {
        $user = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;

        foreach ($reports as $report) {
            (new ReportViewer)->forceFill(['client_id' => $this->client->id, 'user_id' => $user->id, 'report' => $report])->save();
        }

        return $user;
    }

    public function test_client_administrators_see_both_reports(): void
    {
        $this->actingAs($this->admin)->get(route('client.reports.index', $this->client))
            ->assertOk()
            ->assertSee('Completed cards')
            ->assertSee('Open cards')
            ->assertSee(route('client.reports.index', $this->client), false);
    }

    public function test_members_without_a_report_cannot_open_reports(): void
    {
        $member = $this->memberWith();

        $this->actingAs($member)->get(route('client.home', $this->client))
            ->assertOk()
            ->assertDontSee(route('client.reports.index', $this->client), false);
        $this->actingAs($member)->get(route('client.reports.index', $this->client))->assertForbidden();
        $this->actingAs($member)->get(route('client.reports.show', [$this->client, Report::Completed]))->assertForbidden();
        $this->actingAs($member)->get(route('client.reports.download', [$this->client, Report::Open]))->assertForbidden();
    }

    public function test_members_open_only_the_reports_they_were_given(): void
    {
        $member = $this->memberWith(Report::Open);

        $this->actingAs($member)->get(route('client.reports.index', $this->client))
            ->assertOk()
            ->assertSee('Open cards')
            ->assertDontSee('Completed cards');
        $this->actingAs($member)->get(route('client.reports.show', [$this->client, Report::Open]))->assertOk();
        $this->actingAs($member)->get(route('client.reports.show', [$this->client, Report::Completed]))->assertForbidden();
    }

    public function test_people_outside_the_client_cannot_open_reports(): void
    {
        $outsider = Membership::factory()->admin()->create()->user;

        $this->actingAs($outsider)->get(route('client.reports.show', [$this->client, Report::Open]))->assertNotFound();
    }

    public function test_an_unknown_report_is_not_found(): void
    {
        $this->actingAs($this->admin)->get('/'.$this->client->slug.'/reports/velocity')->assertNotFound();
    }

    public function test_the_completed_report_lists_done_cards_with_their_dates_and_time_open(): void
    {
        $card = $this->card($this->done, 'Launch page', '2026-11-28 08:00:00', '2026-12-01 12:30:00');
        $card->assignees()->attach($this->admin->id, ['client_id' => $this->client->id]);
        $this->card($this->done, 'Archived but done', '2026-11-30 08:00:00', '2026-11-30 09:00:00', ['archived_at' => now()]);
        $this->card($this->doing, 'Still going', '2026-11-28 08:00:00', '2026-11-29 08:00:00');
        $this->card($this->done, 'Done long ago', '2026-09-01 08:00:00', '2026-09-02 08:00:00');

        $this->actingAs($this->admin)->get(route('client.reports.show', [$this->client, Report::Completed]))
            ->assertOk()
            ->assertSee('2 cards')
            ->assertSee('completed from 4 Nov 2026 to 3 Dec 2026')
            ->assertSeeInOrder([
                '#'.$card->number, 'Launch page', 'Website', $this->admin->name,
                '28 Nov 2026, 10:00', '1 Dec 2026, 14:30', '3 d 4 h',
                'Archived but done', 'archived', 'Unassigned', '1 h',
            ])
            ->assertDontSee('Still going')
            ->assertDontSee('Done long ago');
    }

    public function test_the_completed_report_filters_by_board_and_date_range(): void
    {
        $this->card($this->done, 'Done long ago', '2026-09-01 08:00:00', '2026-09-02 08:00:00');
        $this->card($this->done, 'Done this week', '2026-12-01 08:00:00', '2026-12-02 08:00:00');
        $other = Board::factory()->for($this->client)->create(['name' => 'Shop']);
        $otherDone = Swimlane::factory()->for($other)->create(['name' => 'Done']);
        $other->forceFill(['done_swimlane_id' => $otherDone->id])->save();
        $this->card($otherDone, 'Shop card', '2026-09-01 08:00:00', '2026-09-05 08:00:00');

        $this->actingAs($this->admin)->get(route('client.reports.show', [$this->client, Report::Completed, 'from' => '2026-09-01', 'to' => '2026-09-30', 'board' => $this->board->id]))
            ->assertSee('Done long ago')
            ->assertDontSee('Done this week')
            ->assertDontSee('Shop card');

        // Reversed dates are swapped; a nonsense board means all boards.
        $this->actingAs($this->admin)->get(route('client.reports.show', [$this->client, Report::Completed, 'from' => '2026-09-30', 'to' => '2026-09-01', 'board' => 'nonsense']))
            ->assertSee('Done long ago')
            ->assertSee('Shop card');
    }

    public function test_the_open_report_lists_open_cards_with_their_swimlane_and_time_open(): void
    {
        $waiting = $this->card($this->todo, 'Waiting', '2026-12-01 08:00:00', '2026-12-01 08:00:00');
        $working = $this->card($this->doing, 'Working', '2026-11-20 08:00:00', '2026-11-22 13:00:00');
        $this->card($this->done, 'Finished', '2026-11-20 08:00:00', '2026-11-22 08:00:00');
        $this->card($this->todo, 'Archived open card', '2026-11-20 08:00:00', '2026-11-20 08:00:00', ['archived_at' => now()]);
        $this->card(Swimlane::factory()->for($this->board)->archived()->create(['name' => 'Old lane']), 'In archived lane', '2026-11-20 08:00:00', '2026-11-20 08:00:00');
        $noDone = Swimlane::factory()->for(Board::factory()->for($this->client)->create(['name' => 'No done lane']))->create(['name' => 'Done']);
        $this->card($noDone, 'Board without Done', '2026-11-25 08:00:00', '2026-11-25 08:00:00');

        $this->actingAs($this->admin)->get(route('client.reports.show', [$this->client, Report::Open]))
            ->assertOk()
            ->assertSee('3 cards')
            ->assertSeeInOrder([
                '#'.$working->number, 'Working', 'Unassigned', '20 Nov 2026, 10:00', 'Doing', '22 Nov 2026, 15:00', '2 d 5 h',
                'Board without Done',
                '#'.$waiting->number, 'Waiting', 'To do', '1 Dec 2026, 10:00', '0 min',
            ])
            ->assertDontSee('Finished')
            ->assertDontSee('Archived open card')
            ->assertDontSee('In archived lane');
    }

    public function test_the_open_report_filters_by_swimlane_of_the_chosen_board(): void
    {
        $this->card($this->todo, 'Waiting', '2026-12-01 08:00:00', '2026-12-01 08:00:00');
        $this->card($this->doing, 'Working', '2026-11-20 08:00:00', '2026-11-22 13:00:00');

        $this->actingAs($this->admin)->get(route('client.reports.show', [$this->client, Report::Open, 'board' => $this->board->id, 'swimlane' => $this->doing->id]))
            ->assertSee('Working')
            ->assertDontSee('Waiting');

        // Without a board, the swimlane filter is ignored.
        $this->actingAs($this->admin)->get(route('client.reports.show', [$this->client, Report::Open, 'swimlane' => $this->doing->id]))
            ->assertSee('Working')
            ->assertSee('Waiting');
    }

    public function test_members_see_only_cards_on_boards_they_can_see(): void
    {
        $member = $this->memberWith(Report::Open);
        $this->card($this->todo, 'On my board', '2026-12-01 08:00:00', '2026-12-01 08:00:00');
        $hidden = Swimlane::factory()->for(Board::factory()->for($this->client)->create(['name' => 'Secret']))->create();
        $this->card($hidden, 'On a board I cannot see', '2026-12-01 08:00:00', '2026-12-01 08:00:00');
        $elsewhere = Swimlane::factory()->for(Board::factory()->for(Client::factory()->create()))->create();
        $this->card($elsewhere, 'Other client card', '2026-12-01 08:00:00', '2026-12-01 08:00:00');

        $this->actingAs($member)->get(route('client.reports.show', [$this->client, Report::Open]))
            ->assertSee('On my board')
            ->assertDontSee('On a board I cannot see')
            ->assertDontSee('Secret')
            ->assertDontSee('Other client card');

        $this->actingAs($this->admin)->get(route('client.reports.show', [$this->client, Report::Open]))
            ->assertSee('On a board I cannot see')
            ->assertDontSee('Other client card');
    }

    public function test_the_csv_download_has_the_same_rows(): void
    {
        $card = $this->card($this->done, '=HYPERLINK("x")', '2026-11-28 08:00:00', '2026-12-01 12:30:00');
        $card->assignees()->attach($this->admin->id, ['client_id' => $this->client->id]);
        $this->card($this->doing, 'Still going', '2026-11-28 08:00:00', '2026-11-29 08:00:00');

        $response = $this->actingAs($this->admin)->get(route('client.reports.download', [$this->client, Report::Completed, 'board' => $this->board->id]));

        $response->assertOk()->assertDownload($this->client->slug.'-completed-cards-2026-12-03.csv');
        $lines = array_map(str_getcsv(...), explode("\n", trim($response->streamedContent())));
        $this->assertSame(['Card ID', 'Title', 'Board', 'Assigned to', 'Created (Africa/Johannesburg)', 'Completed (Africa/Johannesburg)', 'Open for', 'Open for (days)'], $lines[0]);
        $this->assertSame([(string) $card->number, '\'=HYPERLINK("x")', 'Website', $this->admin->name, '2026-11-28 10:00', '2026-12-01 14:30', '3 d 4 h', '3.19'], $lines[1]);
        $this->assertCount(2, $lines);
    }

    public function test_the_open_csv_names_the_swimlane(): void
    {
        $card = $this->card($this->doing, 'Working', '2026-11-20 08:00:00', '2026-11-22 13:00:00');

        $response = $this->actingAs($this->admin)->get(route('client.reports.download', [$this->client, Report::Open]));

        $lines = array_map(str_getcsv(...), explode("\n", trim($response->streamedContent())));
        $this->assertSame('Swimlane', $lines[0][5]);
        $this->assertSame([(string) $card->number, 'Working', 'Website', 'Unassigned', '2026-11-20 10:00', 'Doing', '2026-11-22 15:00', '2 d 5 h', '2.21'], $lines[1]);
    }
}
