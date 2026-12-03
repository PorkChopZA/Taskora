<?php

namespace Tests\Feature\Admin;

use App\Enums\ActivityType;
use App\Models\Attachment;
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

/**
 * The platform administrators' charts on the dashboard: incoming cards, activity and files uploaded in every customer, or one
 * customer and one of its boards, under the same filters; and each customer's open cards.
 */
class IncomingCardsControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $platformAdmin;

    private Client $acme;

    private Client $zebra;

    private Board $website;

    private Board $payroll;

    private Board $fleet;

    protected function setUp(): void
    {
        parent::setUp();

        // 12:30 on 29 November for a viewer in Johannesburg (UTC+2).
        Date::setTestNow('2026-11-29 10:30:00');
        $this->platformAdmin = User::factory()->platformAdmin()->create(['timezone' => 'Africa/Johannesburg']);
        $this->acme = Client::factory()->create(['name' => 'Acme Design']);
        $this->zebra = Client::factory()->create(['name' => 'Zebra Logistics']);
        $this->website = Board::factory()->for($this->acme)->create(['name' => 'Website']);
        $this->payroll = Board::factory()->for($this->acme)->create(['name' => 'Payroll']);
        $this->fleet = Board::factory()->for($this->zebra)->create(['name' => 'Fleet']);
        $this->cardOn($this->website);
        $this->cardOn($this->website);
        $this->cardOn($this->payroll);
        $this->cardOn($this->fleet);
    }

    private function cardOn(Board $board, string $createdAt = '2026-11-29 09:00:00'): Card
    {
        return Card::factory()->for(Swimlane::factory()->for($board))->create(['created_at' => $createdAt]);
    }

    /**
     * @param  array<string, string>  $query
     */
    private function chart(array $query = []): HTMLDocument
    {
        $response = $this->actingAs($this->platformAdmin)->get(route('admin.incoming-cards', $query))->assertOk();

        return HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
    }

    private function total(HTMLDocument $chart): int
    {
        return (int) $chart->querySelector('[data-incoming-total]')->textContent;
    }

    public function test_the_dashboard_shows_platform_administrators_every_customers_cards(): void
    {
        $page = HTMLDocument::createFromString(
            $this->actingAs($this->platformAdmin)->get(route('dashboard'))->assertOk()->getContent(),
            LIBXML_NOERROR,
        );

        $this->assertSame(4, $this->total($page));
        $this->assertSame('All customers · All boards', trim($page->querySelector('[data-incoming-scope]')->textContent));
        $this->assertSame(route('admin.incoming-cards'), $page->querySelector('form[data-incoming-cards-form]')->getAttribute('data-incoming-cards-url'));
    }

    public function test_the_chart_narrows_to_one_customer_and_one_board(): void
    {
        $customer = $this->chart(['client' => $this->acme->id]);
        $this->assertSame(3, $this->total($customer));
        $this->assertCount(3, $customer->querySelectorAll('select[name="board"] option'));
        $this->assertSame('Acme Design · All boards', trim($customer->querySelector('[data-incoming-scope]')->textContent));

        $board = $this->chart(['client' => $this->acme->id, 'board' => $this->website->id]);
        $this->assertSame(2, $this->total($board));
        $this->assertSame('Acme Design · Website', trim($board->querySelector('[data-incoming-scope]')->textContent));
    }

    public function test_a_board_chosen_across_all_customers_names_its_customer(): void
    {
        $chart = $this->chart(['board' => $this->fleet->id]);

        $this->assertSame(1, $this->total($chart));
        $this->assertSame('Zebra Logistics · Fleet', trim($chart->querySelector('[data-incoming-scope]')->textContent));
        $this->assertCount(2, $chart->querySelectorAll('select[name="board"] optgroup'));
    }

    public function test_a_board_of_another_customer_and_unknown_filters_are_ignored(): void
    {
        $chart = $this->chart(['client' => $this->acme->id, 'board' => $this->fleet->id, 'range' => '1y']);

        $this->assertSame(3, $this->total($chart));
        $this->assertTrue($chart->querySelector('input[name="range"][value="24h"]')->hasAttribute('checked'));
        $this->assertSame(4, $this->total($this->chart(['client' => 'not-a-client'])));
    }

    public function test_archived_boards_deleted_customers_and_old_cards_are_left_out_but_suspended_customers_count(): void
    {
        $this->cardOn(Board::factory()->for($this->acme)->archived()->create());
        $this->cardOn(Board::factory()->for(Client::factory()->suspended())->create());
        $gone = Client::factory()->create();
        $this->cardOn(Board::factory()->for($gone)->create());
        $gone->delete();
        $this->cardOn($this->website, '2026-11-28 10:00:00');

        // The 24 hours start at 13:00 on 28 November in Johannesburg, after the card created at 12:00 there.
        $this->assertSame(5, $this->total($this->chart()));
        $this->assertSame(6, $this->total($this->chart(['range' => '7d'])));
    }

    public function test_people_who_are_not_platform_administrators_neither_see_nor_reach_it(): void
    {
        $user = User::factory()->create();
        Membership::factory()->admin()->for($user)->for($this->acme)->create();
        Membership::factory()->for($user)->for($this->zebra)->create();

        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertDontSee('data-incoming-cards', false);
        $this->actingAs($user)->get(route('admin.incoming-cards'))->assertForbidden();
    }

    public function test_the_activity_chart_sums_every_customers_changes_under_the_same_filters(): void
    {
        $fleetCard = Card::query()->withoutGlobalScopes()->where('board_id', $this->fleet->id)->first();
        $websiteCard = Card::query()->withoutGlobalScopes()->where('board_id', $this->website->id)->first();
        $fleetCard->recordActivity(ActivityType::Renamed, null, ['from' => 'a', 'to' => 'b']);
        $fleetCard->recordActivity(ActivityType::DescriptionChanged, null);
        $websiteCard->recordActivity(ActivityType::DescriptionChanged, null);
        $this->travelTo('2026-11-25 10:00:00');
        $websiteCard->recordActivity(ActivityType::DescriptionChanged, null);
        $this->travelBack();
        Date::setTestNow('2026-11-29 10:30:00');
        $archived = $this->cardOn(Board::factory()->for($this->acme)->archived()->create());
        $archived->recordActivity(ActivityType::DescriptionChanged, null);

        $activityTotal = fn (HTMLDocument $chart): int => (int) $chart->querySelector('[data-activity-total]')->textContent;

        $this->assertSame(3, $activityTotal($this->chart()));
        $this->assertSame(4, $activityTotal($this->chart(['range' => '7d'])));
        $this->assertSame(2, $activityTotal($this->chart(['client' => $this->acme->id, 'range' => '7d'])));
        $this->assertSame(2, $activityTotal($this->chart(['board' => $this->fleet->id])));
        $this->assertSame(0, $activityTotal($this->chart(['board' => $this->payroll->id])));
    }

    public function test_the_files_chart_counts_every_customers_uploads_under_the_same_filters(): void
    {
        $fleetCard = Card::query()->withoutGlobalScopes()->where('board_id', $this->fleet->id)->first();
        $websiteCard = Card::query()->withoutGlobalScopes()->where('board_id', $this->website->id)->first();
        Attachment::factory()->for($fleetCard)->create(['size_bytes' => 1_048_576]);
        Attachment::factory()->for($fleetCard)->create(['size_bytes' => 524_288]);
        Attachment::factory()->for($websiteCard)->create(['size_bytes' => 250_000]);
        Attachment::factory()->for($websiteCard)->create(['created_at' => '2026-11-25 10:00:00', 'size_bytes' => 100]);
        Attachment::factory()->for($this->cardOn(Board::factory()->for($this->acme)->archived()->create()))->create();

        $uploads = fn (HTMLDocument $chart): int => (int) $chart->querySelector('[data-uploads-total]')->textContent;

        $this->assertSame(3, $uploads($this->chart()));
        $this->assertSame(4, $uploads($this->chart(['range' => '7d'])));
        $this->assertSame(2, $uploads($this->chart(['client' => $this->acme->id, 'range' => '7d'])));
        $this->assertSame(2, $uploads($this->chart(['board' => $this->fleet->id])));
        $this->assertSame(0, $uploads($this->chart(['board' => $this->payroll->id])));
        $this->assertSame('1.5 MB in all', trim($this->chart(['board' => $this->fleet->id])->querySelector('[data-uploads-size]')->textContent));
    }

    public function test_the_dashboard_shows_both_charts_inside_the_part_that_filters_swap(): void
    {
        $page = HTMLDocument::createFromString(
            $this->actingAs($this->platformAdmin)->get(route('dashboard'))->assertOk()->getContent(),
            LIBXML_NOERROR,
        );

        $swapped = $page->querySelector('[data-incoming-cards]');
        $this->assertNotNull($swapped->querySelector('[data-incoming-total]'));
        $this->assertNotNull($swapped->querySelector('[data-activity-total]'));
        $this->assertNotNull($swapped->querySelector('[data-uploads-total]'));
        $this->assertCount(24, $swapped->querySelectorAll('[data-activity-chart] table tbody tr'));
    }

    public function test_the_dashboard_shows_each_customers_open_cards_as_bars_most_first(): void
    {
        Card::factory()->for(Swimlane::factory()->for($this->fleet))->archived()->create();
        Card::factory()->for(Swimlane::factory()->archived()->for($this->fleet))->create();
        $this->cardOn(Board::factory()->for($this->zebra)->archived()->create());
        $done = Swimlane::factory()->for($this->website)->create(['name' => 'Done']);
        $this->website->forceFill(['done_swimlane_id' => $done->id])->save();
        Card::factory()->for($done)->create();
        Client::factory()->suspended()->create(['name' => 'Bayside Books']);
        $gone = Client::factory()->create(['name' => 'Gone Ltd']);
        $this->cardOn(Board::factory()->for($gone)->create());
        $gone->delete();

        $page = HTMLDocument::createFromString(
            $this->actingAs($this->platformAdmin)->get(route('dashboard'))->assertOk()->getContent(),
            LIBXML_NOERROR,
        );

        $rows = collect($page->querySelectorAll('[data-open-cards-per-customer] table tbody tr'))
            ->map(fn ($row): array => [trim($row->querySelector('th')->textContent), (int) $row->querySelector('td')->textContent])
            ->all();
        $this->assertSame([['Acme Design', 3], ['Zebra Logistics', 1], ['Bayside Books', 0]], $rows);
        $this->assertCount(3, $page->querySelectorAll('[data-open-cards-per-customer] [data-chart-bar]'));
        $this->assertSame('Acme Design: 3', $page->querySelector('[data-chart-bar]')->getAttribute('title'));
    }

    public function test_people_who_are_not_platform_administrators_do_not_see_open_cards_per_customer(): void
    {
        $user = User::factory()->create();
        Membership::factory()->admin()->for($user)->for($this->acme)->create();
        Membership::factory()->for($user)->for($this->zebra)->create();

        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertDontSee('Open cards per customer');
    }
}
