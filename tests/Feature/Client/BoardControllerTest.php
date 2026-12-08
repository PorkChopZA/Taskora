<?php

namespace Tests\Feature\Client;

use App\Enums\ActivityType;
use App\Enums\BoardIcon;
use App\Enums\LabelColour;
use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use App\Models\Label;
use App\Models\Membership;
use App\Models\Swimlane;
use App\Models\User;
use Carbon\CarbonImmutable;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BoardControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private User $member;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->onPlan('team')->create(['name' => 'Acme Design', 'slug' => 'acme']);
        $this->member = Membership::factory()->for($this->client)->create()->user;
        $this->admin = Membership::factory()->for($this->client)->admin()->create()->user;
    }

    public function test_index_lists_active_boards_by_name_and_archived_boards_separately(): void
    {
        Board::factory()->for($this->client)->create(['name' => 'Website relaunch']);
        Board::factory()->for($this->client)->create(['name' => 'Annual report']);
        Board::factory()->for($this->client)->archived()->create(['name' => 'Old campaign']);
        Board::factory()->create(['name' => 'Another client board']);
        $this->giveMemberAccessToEveryBoard();

        $this->actingAs($this->member)->get(route('client.boards.index', $this->client))
            ->assertOk()
            ->assertSeeInOrder(['Annual report', 'Website relaunch', 'Archived boards', 'Old campaign'])
            ->assertDontSee('Another client board');
    }

    public function test_index_shows_how_many_cards_each_board_has_outside_its_done_swimlane(): void
    {
        $website = Board::factory()->for($this->client)->create(['name' => 'Website relaunch']);
        $todo = Swimlane::factory()->for($website)->create(['name' => 'To do', 'position' => 1024]);
        $doing = Swimlane::factory()->for($website)->create(['name' => 'Doing', 'position' => 2048]);
        $done = Swimlane::factory()->for($website)->create(['name' => 'Done', 'position' => 3072]);
        $parked = Swimlane::factory()->for($website)->create(['name' => 'Parked', 'position' => 4096, 'archived_at' => now()]);
        $website->forceFill(['done_swimlane_id' => $done->id])->save();
        Card::factory()->for($todo)->count(2)->create();
        Card::factory()->for($doing)->create();
        Card::factory()->for($doing)->archived()->create();
        Card::factory()->for($done)->count(3)->create();
        Card::factory()->for($parked)->create();
        $report = Board::factory()->for($this->client)->create(['name' => 'Annual report']);
        Card::factory()->for(Swimlane::factory()->for($report)->state(['name' => 'Published']))->create();
        $this->giveMemberAccessToEveryBoard();

        $page = HTMLDocument::createFromString(
            $this->actingAs($this->member)->get(route('client.boards.index', $this->client))->assertOk()->getContent(),
            LIBXML_NOERROR,
        );

        $chips = collect($page->querySelectorAll('[data-unfinished-count]'))
            ->map(fn ($chip): array => [$chip->getAttribute('data-unfinished-count'), $chip->getAttribute('title')])
            ->all();
        $this->assertSame([['1', '1 card on the board'], ['3', '3 cards not in Done']], $chips);
    }

    public function test_index_shows_each_boards_activity_over_the_last_30_days_by_local_day(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-30 12:00', 'UTC'));
        $this->member->forceFill(['timezone' => 'Africa/Johannesburg'])->save();
        $board = Board::factory()->for($this->client)->create(['name' => 'Website relaunch']);
        $quiet = Board::factory()->for($this->client)->create(['name' => 'Annual report']);
        $this->giveMemberAccessToEveryBoard();
        $card = Card::factory()->for(Swimlane::factory()->for($board))->create();
        $logAt = function (string $utc, ActivityType $type) use ($card): void {
            $this->travelTo(CarbonImmutable::parse($utc, 'UTC'));
            $card->recordActivity($type, $this->member);
        };
        $logAt('2026-10-31 21:59', ActivityType::Renamed);
        $logAt('2026-10-31 22:00', ActivityType::DescriptionChanged);
        $logAt('2026-11-29 22:30', ActivityType::Archived);
        $logAt('2026-11-30 09:00', ActivityType::Restored);
        $logAt('2026-11-30 10:00', ActivityType::Commented);
        $this->travelTo(CarbonImmutable::parse('2026-11-30 12:00', 'UTC'));

        $page = HTMLDocument::createFromString(
            $this->actingAs($this->member)->get(route('client.boards.index', $this->client))->assertOk()->getContent(),
            LIBXML_NOERROR,
        );

        // 31 Oct 23:59 Johannesburg is before the window; 1 Nov 00:00 is its first day; 30 Nov 00:30 local is today.
        $this->assertSame(['0', '4'], collect($page->querySelectorAll('[data-board-activity]'))->map->getAttribute('data-board-activity')->all());
        $rows = collect($page->querySelectorAll('[data-board-activity="4"] table tbody tr'))
            ->map(fn ($row): array => [$row->querySelector('th')->textContent, $row->querySelector('td')->textContent]);
        $this->assertCount(30, $rows);
        $this->assertSame(['Sun 1 Nov', '1'], $rows->first());
        $this->assertSame(['Mon 30 Nov', '3'], $rows->last());
        $this->assertSame(4, $rows->sum(fn (array $row): int => (int) $row[1]));
        $this->assertCount(30, $page->querySelectorAll('[data-board-activity="0"] [data-sparkline-point]'));
    }

    public function test_index_shows_an_empty_state_when_there_are_no_boards(): void
    {
        $this->actingAs($this->admin)->get(route('client.boards.index', $this->client))
            ->assertOk()
            ->assertSee('No boards yet')
            ->assertSee('Create the first board for Acme Design.')
            ->assertDontSee('Archived boards');
    }

    public function test_a_client_administrator_creates_a_board_and_administers_it(): void
    {
        $response = $this->actingAs($this->admin)->post(route('client.boards.store', $this->client), [
            'name' => '  Website   relaunch ',
            'description' => '  Everything for the new site.  ',
        ]);

        $board = Board::sole();
        $response->assertRedirect(route('client.boards.show', [$this->client, $board]));
        $response->assertSessionHas('status', 'Created Website relaunch.');
        $this->assertSame('Website relaunch', $board->name);
        $this->assertSame('Everything for the new site.', $board->description);
        $this->assertTrue($board->client->is($this->client));
        $this->assertTrue($board->creator->is($this->admin));
        $this->assertSame([$this->admin->id], $board->admins()->pluck('users.id')->all());
        $this->assertSame($this->client->id, $board->admins()->sole()->pivot->client_id);
        $this->assertFalse($board->isArchived());
        $this->assertSame('Done', $board->fresh()->doneSwimlane->name);
        $this->assertSame(BoardIcon::Folder, $board->fresh()->icon);
        $this->assertNull($board->fresh()->colour);
    }

    public function test_an_empty_description_is_stored_as_null(): void
    {
        $this->actingAs($this->admin)->post(route('client.boards.store', $this->client), ['name' => 'Board', 'description' => '   ']);

        $this->assertNull(Board::sole()->description);
    }

    public function test_a_board_needs_a_name_of_at_most_120_characters(): void
    {
        $this->actingAs($this->admin)->post(route('client.boards.store', $this->client), ['name' => ''])
            ->assertSessionHasErrors(['name' => 'The name field is required.']);
        $this->actingAs($this->admin)->post(route('client.boards.store', $this->client), ['name' => str_repeat('a', 121)])
            ->assertSessionHasErrors(['name' => 'The name field must not be greater than 120 characters.']);

        $this->assertSame(0, Board::count());
    }

    public function test_a_client_id_in_the_request_is_ignored(): void
    {
        $other = Client::factory()->create();

        $this->actingAs($this->admin)->post(route('client.boards.store', $this->client), ['name' => 'Board', 'client_id' => $other->id]);

        $this->assertTrue(Board::sole()->client->is($this->client));
    }

    public function test_a_member_cannot_create_a_board_or_see_the_form(): void
    {
        $this->actingAs($this->member)->post(route('client.boards.store', $this->client), ['name' => 'Board'])->assertForbidden();
        $this->assertSame(0, Board::count());

        $this->actingAs($this->member)->get(route('client.boards.index', $this->client))
            ->assertOk()
            ->assertDontSee('Create board')
            ->assertSee('No boards to show')
            ->assertSee('You only see the boards an administrator of Acme Design has given you access to.');

        $this->actingAs($this->admin)->get(route('client.boards.index', $this->client))
            ->assertSee('Create board');
    }

    public function test_show_displays_the_board(): void
    {
        $board = Board::factory()->for($this->client)->create(['name' => 'Website relaunch', 'description' => 'Everything for the new site.']);
        $board->addMember($this->member);

        $this->actingAs($this->member)->get(route('client.boards.show', [$this->client, $board]))
            ->assertOk()
            ->assertSee('Website relaunch')
            ->assertSee('Everything for the new site.');
    }

    public function test_show_hides_the_cards_that_do_not_match_the_filters_and_counts_the_rest(): void
    {
        $board = Board::factory()->for($this->client)->create();
        $todo = Swimlane::factory()->for($board)->create(['name' => 'To do', 'position' => 1024]);
        $doing = Swimlane::factory()->for($board)->create(['name' => 'Doing', 'position' => 2048]);
        $urgent = Label::factory()->for($board)->create(['name' => 'Urgent']);
        $homepage = Card::factory()->for($todo)->create(['title' => 'Homepage copy', 'priority' => 'high']);
        $homepage->assignees()->attach($this->member->id, ['client_id' => $this->client->id]);
        $homepage->labels()->attach($urgent, ['client_id' => $this->client->id]);
        $footer = Card::factory()->for($todo)->create(['title' => 'Footer links', 'priority' => 'high']);
        $hero = Card::factory()->for($doing)->create(['title' => 'Homepage hero image', 'priority' => 'low']);

        $this->assertSame([$homepage->id], $this->shownCardIds($board, ['priority' => 'high', 'assignee' => $this->member->id, 'label' => $urgent->id]));
        $this->assertSame([$homepage->id, $hero->id], $this->shownCardIds($board, ['search' => 'HOMEPAGE']));
        $this->assertSame([$footer->id, $hero->id], $this->shownCardIds($board, ['assignee' => 'none']));
        $this->assertSame([$hero->id], $this->shownCardIds($board, ['search' => '#'.$hero->number]));

        $page = $this->boardPage($board, ['search' => 'homepage']);
        $counts = collect($page->querySelectorAll('[data-card-count]'))->map(fn ($badge): string => $badge->textContent)->all();
        $this->assertSame(['1', '1'], $counts);
        $this->assertStringContainsString('Showing 2 of 3 cards.', $page->querySelector('[data-board-filters-summary]')->textContent);
        $this->assertFalse($page->querySelector('[data-board-filters-clear]')->hasAttribute('hidden'));
    }

    public function test_show_ignores_filter_values_that_do_not_belong_to_the_board(): void
    {
        $board = Board::factory()->for($this->client)->create();
        $todo = Swimlane::factory()->for($board)->create();
        $card = Card::factory()->for($todo)->create();
        $otherLabel = Label::factory()->create();

        $this->assertSame([$card->id], $this->shownCardIds($board, [
            'priority' => 'urgent',
            'assignee' => User::factory()->create()->id,
            'label' => $otherLabel->id,
            'search' => ['not', 'a', 'string'],
        ]));
        $this->assertTrue($this->boardPage($board, [])->querySelector('[data-board-filters-clear]')->hasAttribute('hidden'));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function boardPage(Board $board, array $filters): HTMLDocument
    {
        $board->addMember($this->member);

        return HTMLDocument::createFromString(
            $this->actingAs($this->member)->get(route('client.boards.show', [$this->client, $board, ...$filters]))->assertOk()->getContent(),
            LIBXML_NOERROR,
        );
    }

    /**
     * The IDs of the cards on the board that the filters leave showing, left to right and top to bottom.
     *
     * @param  array<string, mixed>  $filters
     * @return list<string>
     */
    private function shownCardIds(Board $board, array $filters): array
    {
        return collect($this->boardPage($board, $filters)->querySelectorAll('[data-board] [data-card]'))
            ->reject(fn ($card): bool => $card->hasAttribute('hidden'))
            ->map(fn ($card): string => $card->getAttribute('data-card'))
            ->values()
            ->all();
    }

    public function test_a_board_administrator_can_rename_a_board(): void
    {
        $board = Board::factory()->for($this->client)->create(['name' => 'Old name']);
        $board->admins()->attach($this->member, ['client_id' => $this->client->id]);
        $board->addMember($this->member);

        $this->actingAs($this->member)->get(route('client.boards.edit', [$this->client, $board]))
            ->assertOk()
            ->assertSee('value="Old name"', false);

        $this->actingAs($this->member)
            ->put(route('client.boards.update', [$this->client, $board]), ['name' => 'New name', 'description' => ''])
            ->assertRedirect(route('client.boards.show', [$this->client, $board]))
            ->assertSessionHas('status', 'Saved New name.');

        $this->assertSame('New name', $board->fresh()->name);
    }

    /**
     * The settings page's tab labels and which one is selected.
     *
     * @return array{tabs: list<string>, selected: string, panels: list<string>}
     */
    private function settingsTabs(string $html): array
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
        $tabs = [];
        $selected = '';
        foreach ($document->querySelectorAll('[data-board-settings-tabs] [role=tab]') as $tab) {
            $tabs[] = trim($tab->textContent);
            if ($tab->getAttribute('aria-selected') === 'true') {
                $selected = trim($tab->textContent);
            }
        }
        $panels = [];
        foreach ($document->querySelectorAll('[role=tabpanel][id^=board-settings-panel] > [id]') as $card) {
            $panels[] = $card->getAttribute('id');
        }

        return ['tabs' => $tabs, 'selected' => $selected, 'panels' => $panels];
    }

    public function test_board_settings_are_in_tabs(): void
    {
        $board = Board::factory()->for($this->client)->create();

        $response = $this->actingAs($this->admin)->get(route('client.boards.edit', [$this->client, $board]))->assertOk();

        $this->assertSame([
            'tabs' => ['Board details', 'Board administrators', 'Board access', 'Labels', 'Swimlanes'],
            'selected' => 'Board details',
            'panels' => ['details', 'admins', 'access', 'labels', 'swimlanes'],
        ], $this->settingsTabs($response->getContent()));
    }

    public function test_a_form_sent_back_with_errors_opens_its_tab(): void
    {
        $board = Board::factory()->for($this->client)->create(['name' => 'Website']);
        $page = route('client.boards.edit', [$this->client, $board]);
        $outsider = User::factory()->create();

        $labels = $this->actingAs($this->admin)->from($page)->followingRedirects()
            ->post(route('client.boards.labels.store', [$this->client, $board]), ['name' => '', 'colour' => 'red']);
        $this->assertSame('Labels', $this->settingsTabs($labels->getContent())['selected']);

        $swimlaneColours = $this->actingAs($this->admin)->from($page)->followingRedirects()
            ->put(route('client.boards.swimlane-colours.update', [$this->client, $board]), ['colours' => ['x' => 'pink']]);
        $this->assertSame('Swimlanes', $this->settingsTabs($swimlaneColours->getContent())['selected']);

        $access = $this->actingAs($this->admin)->from($page)->followingRedirects()
            ->post(route('client.boards.members.store', [$this->client, $board]), ['user_id' => $outsider->id]);
        $this->assertSame('Board access', $this->settingsTabs($access->getContent())['selected']);

        $admins = $this->actingAs($this->admin)->from($page)->followingRedirects()
            ->post(route('client.boards.admins.store', [$this->client, $board]), ['user_id' => $outsider->id]);
        $this->assertSame('Board administrators', $this->settingsTabs($admins->getContent())['selected']);
    }

    public function test_a_board_administrator_chooses_the_boards_icon_and_colour(): void
    {
        $board = Board::factory()->for($this->client)->create(['name' => 'Website relaunch']);
        $board->admins()->attach($this->member, ['client_id' => $this->client->id]);
        $board->addMember($this->member);

        $this->actingAs($this->member)->get(route('client.boards.edit', [$this->client, $board]))
            ->assertOk()
            ->assertSee('name="icon" value="rocket-launch"', false)
            ->assertSee('name="colour" value="teal"', false);

        $this->actingAs($this->member)
            ->put(route('client.boards.update', [$this->client, $board]), ['name' => 'Website relaunch', 'icon' => 'rocket-launch', 'colour' => 'teal'])
            ->assertRedirect(route('client.boards.show', [$this->client, $board]));

        $board->refresh();
        $this->assertSame(BoardIcon::RocketLaunch, $board->icon);
        $this->assertSame(LabelColour::Teal, $board->colour);

        $this->actingAs($this->member)->get(route('client.boards.index', $this->client))
            ->assertOk()
            ->assertSee(LabelColour::Teal->chipClasses());
    }

    public function test_an_empty_colour_returns_the_board_to_the_brand_colour(): void
    {
        $board = Board::factory()->for($this->client)->create(['colour' => LabelColour::Red]);
        $board->admins()->attach($this->member, ['client_id' => $this->client->id]);
        $board->addMember($this->member);

        $this->actingAs($this->member)
            ->put(route('client.boards.update', [$this->client, $board]), ['name' => $board->name, 'icon' => 'folder', 'colour' => ''])
            ->assertSessionHasNoErrors();

        $this->assertNull($board->fresh()->colour);
    }

    public function test_a_board_icon_and_colour_must_come_from_the_fixed_sets(): void
    {
        $board = Board::factory()->for($this->client)->create();
        $board->admins()->attach($this->member, ['client_id' => $this->client->id]);
        $board->addMember($this->member);

        $this->actingAs($this->member)
            ->put(route('client.boards.update', [$this->client, $board]), ['name' => $board->name, 'icon' => 'skull', 'colour' => '#ff0000'])
            ->assertSessionHasErrors(['icon', 'colour']);

        $this->assertSame(BoardIcon::Folder, $board->fresh()->icon);
    }

    public function test_a_board_administrator_chooses_the_done_swimlane_or_none(): void
    {
        $board = Board::factory()->for($this->client)->create();
        $board->admins()->attach($this->member, ['client_id' => $this->client->id]);
        $board->addMember($this->member);
        $shipped = Swimlane::factory()->for($board)->create(['name' => 'Shipped']);
        Swimlane::factory()->for($board)->create(['name' => 'Parked', 'archived_at' => now()]);

        $this->actingAs($this->member)->get(route('client.boards.edit', [$this->client, $board]))
            ->assertOk()
            ->assertSee('Done swimlane')
            ->assertSee('<option value="'.$shipped->id.'" >Shipped</option>', false)
            ->assertDontSee('Parked');

        $this->actingAs($this->member)
            ->put(route('client.boards.update', [$this->client, $board]), ['name' => $board->name, 'done_swimlane_id' => $shipped->id])
            ->assertSessionHasNoErrors();
        $this->assertTrue($board->fresh()->doneSwimlane->is($shipped));

        $this->actingAs($this->member)
            ->put(route('client.boards.update', [$this->client, $board]), ['name' => $board->name, 'done_swimlane_id' => ''])
            ->assertSessionHasNoErrors();
        $this->assertNull($board->fresh()->done_swimlane_id);
    }

    public function test_the_done_swimlane_must_belong_to_the_board(): void
    {
        $board = Board::factory()->for($this->client)->create();
        $board->admins()->attach($this->member, ['client_id' => $this->client->id]);
        $board->addMember($this->member);
        $elsewhere = Swimlane::factory()->for(Board::factory()->for($this->client))->create();

        $this->actingAs($this->member)
            ->put(route('client.boards.update', [$this->client, $board]), ['name' => $board->name, 'done_swimlane_id' => $elsewhere->id])
            ->assertSessionHasErrors('done_swimlane_id');

        $this->assertNull($board->fresh()->done_swimlane_id);
    }

    public function test_a_member_who_does_not_administer_the_board_cannot_change_its_settings(): void
    {
        $board = Board::factory()->for($this->client)->create(['name' => 'Old name']);
        $board->addMember($this->member);

        $this->actingAs($this->member)->get(route('client.boards.edit', [$this->client, $board]))->assertForbidden();
        $this->actingAs($this->member)->put(route('client.boards.update', [$this->client, $board]), ['name' => 'New name'])->assertForbidden();
        $this->actingAs($this->member)->get(route('client.boards.show', [$this->client, $board]))
            ->assertOk()
            ->assertDontSee(route('client.boards.edit', [$this->client, $board]));

        $this->assertSame('Old name', $board->fresh()->name);
    }

    public function test_a_board_from_another_client_gets_404_on_every_board_page(): void
    {
        $elsewhere = Board::factory()->create(['name' => 'Secret']);

        $this->actingAs($this->member)->get(route('client.boards.show', [$this->client, $elsewhere]))->assertNotFound();
        $this->actingAs($this->member)->get(route('client.boards.edit', [$this->client, $elsewhere]))->assertNotFound();
        $this->actingAs($this->member)->put(route('client.boards.update', [$this->client, $elsewhere]), ['name' => 'Hacked'])->assertNotFound();
        $this->actingAs($this->member)->post(route('client.boards.archive', [$this->client, $elsewhere]))->assertNotFound();

        $this->assertSame('Secret', $elsewhere->fresh()->name);
        $this->assertFalse($elsewhere->fresh()->isArchived());
    }

    public function test_a_malformed_board_id_gets_404(): void
    {
        $this->actingAs($this->member)->get('/acme/boards/not-a-uuid')->assertNotFound();
    }

    public function test_the_sidebar_marks_boards_as_the_current_section(): void
    {
        $board = Board::factory()->for($this->client)->create();
        $board->addMember($this->member);

        $this->actingAs($this->member)->get(route('client.boards.show', [$this->client, $board]))
            ->assertSee('href="'.route('client.boards.index', $this->client).'"'."\n        ".'class', false);
    }

    /**
     * Give the plain member access to every board of the client (ADR-30), as a client administrator would.
     */
    private function giveMemberAccessToEveryBoard(): void
    {
        $this->client->boards()->get()->each(fn (Board $board) => $board->addMember($this->member));
    }
}
