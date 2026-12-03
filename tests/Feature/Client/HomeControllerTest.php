<?php

namespace Tests\Feature\Client;

use App\Enums\ActivityType;
use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\Swimlane;
use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Tests\TestCase;

class HomeControllerTest extends TestCase
{
    use RefreshDatabase;

    private function homeFor(User $user, Client $client): HTMLDocument
    {
        $response = $this->actingAs($user)->get(route('client.home', $client))->assertOk();

        return HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
    }

    /**
     * A card on an active board and swimlane in the client, with the given attributes.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function cardIn(Client $client, array $attributes = [], ?Swimlane $swimlane = null): Card
    {
        $swimlane ??= Swimlane::factory()->for(Board::factory()->for($client))->create();

        return Card::factory()->for($swimlane)->create($attributes);
    }

    public function test_needs_attention_lists_overdue_due_this_week_and_added_by_me(): void
    {
        Date::setTestNow('2026-11-27 10:00:00');
        $membership = Membership::factory()->admin()->create();
        $client = $membership->client;
        $this->cardIn($client, ['title' => 'Late report', 'due_on' => '2026-11-20']);
        $this->cardIn($client, ['title' => 'Due Monday', 'due_on' => '2026-11-30']);
        $this->cardIn($client, ['title' => 'Due next month', 'due_on' => '2026-12-20']);
        $this->cardIn($client, ['title' => 'My own card', 'created_by' => $membership->user_id]);

        $page = $this->homeFor($membership->user, $client);

        $this->assertStringContainsString('Late report', $page->getElementById('attention-panel-1')->textContent);
        $this->assertStringNotContainsString('Due Monday', $page->getElementById('attention-panel-1')->textContent);
        $this->assertStringContainsString('Due Monday', $page->getElementById('attention-panel-2')->textContent);
        $this->assertStringNotContainsString('Due next month', $page->getElementById('attention-panel-2')->textContent);
        $this->assertStringContainsString('My own card', $page->getElementById('attention-panel-3')->textContent);
        $this->assertStringNotContainsString('Late report', $page->getElementById('attention-panel-3')->textContent);
        $this->assertTrue($page->getElementById('attention-panel-2')->hasAttribute('hidden'));
    }

    public function test_assigned_to_me_is_the_first_tab_and_lists_only_my_assigned_cards(): void
    {
        $membership = Membership::factory()->admin()->create();
        $mine = $this->cardIn($membership->client, ['title' => 'Mine to do']);
        $mine->assignees()->attach($membership->user_id, ['client_id' => $membership->client_id]);
        $theirs = $this->cardIn($membership->client, ['title' => 'Someone else']);
        $theirs->assignees()->attach(Membership::factory()->for($membership->client)->create()->user_id, ['client_id' => $membership->client_id]);

        $page = $this->homeFor($membership->user, $membership->client);

        $this->assertSame('Assigned to me', trim($page->getElementById('attention-tab-0')->textContent));
        $this->assertStringContainsString('Mine to do', $page->getElementById('attention-panel-0')->textContent);
        $this->assertStringNotContainsString('Someone else', $page->getElementById('attention-panel-0')->textContent);
    }

    public function test_archived_cards_swimlanes_and_boards_and_other_clients_are_left_out(): void
    {
        Date::setTestNow('2026-11-27 10:00:00');
        $membership = Membership::factory()->admin()->create();
        $client = $membership->client;
        $this->cardIn($client, ['title' => 'Visible overdue', 'due_on' => '2026-11-01']);
        $this->cardIn($client, ['title' => 'Archived card', 'due_on' => '2026-11-01', 'archived_at' => now()]);
        $this->cardIn($client, ['title' => 'On archived swimlane', 'due_on' => '2026-11-01'], Swimlane::factory()->archived()->for(Board::factory()->for($client))->create());
        $this->cardIn($client, ['title' => 'On archived board', 'due_on' => '2026-11-01'], Swimlane::factory()->for(Board::factory()->archived()->for($client))->create());
        $this->cardIn(Client::factory()->create(), ['title' => 'Other client card', 'due_on' => '2026-11-01']);

        $this->actingAs($membership->user)->get(route('client.home', $client))
            ->assertOk()
            ->assertSee('Visible overdue')
            ->assertSee('1 overdue')
            ->assertDontSee('Archived card')
            ->assertDontSee('On archived swimlane')
            ->assertDontSee('On archived board')
            ->assertDontSee('Other client card');
    }

    public function test_cards_in_their_boards_done_swimlane_are_left_out_everywhere_on_the_overview(): void
    {
        Date::setTestNow('2026-11-27 10:00:00');
        $membership = Membership::factory()->admin()->create();
        $client = $membership->client;
        $board = Board::factory()->for($client)->create(['name' => 'Website']);
        $doing = Swimlane::factory()->for($board)->create(['name' => 'Doing']);
        $done = Swimlane::factory()->for($board)->create(['name' => 'Done']);
        $board->forceFill(['done_swimlane_id' => $done->id])->save();

        $open = $this->cardIn($client, ['title' => 'Still open', 'due_on' => '2026-11-01', 'created_by' => $membership->user_id], $doing);
        $finished = $this->cardIn($client, ['title' => 'Already finished', 'due_on' => '2026-11-01', 'created_by' => $membership->user_id], $done);
        foreach ([$open, $finished] as $card) {
            $card->assignees()->attach($membership->user_id, ['client_id' => $client->id]);
            $card->recordActivity(ActivityType::Moved, $membership->user, ['from' => 'To do', 'to' => $card->swimlane->name]);
        }

        $this->actingAs($membership->user)->get(route('client.home', $client))
            ->assertOk()
            ->assertSee('Still open')
            ->assertDontSee('Already finished')
            ->assertSee('1 overdue')
            ->assertSeeInOrder(['Boards', 'Website', '1 card']);
    }

    public function test_recently_moved_lists_the_latest_moves_between_swimlanes_with_links(): void
    {
        $membership = Membership::factory()->admin()->create();
        $older = $this->cardIn($membership->client, ['title' => 'Older move']);
        $newer = $this->cardIn($membership->client, ['title' => 'Newer move']);
        $this->travel(-1)->days();
        $older->recordActivity(ActivityType::Moved, $membership->user, ['from' => 'To do', 'to' => 'Doing']);
        $this->travelBack();
        $newer->recordActivity(ActivityType::Moved, $membership->user, ['from' => 'Doing', 'to' => 'Done']);
        $newer->recordActivity(ActivityType::Renamed, $membership->user, ['from' => 'x', 'to' => 'y']);

        $this->actingAs($membership->user)->get(route('client.home', $membership->client))
            ->assertSeeInOrder(['Recently moved', 'Newer move', 'Doing → Done', 'Older move', 'To do → Doing'])
            ->assertSee('href="'.route('client.boards.cards.show', [$membership->client, $newer->board_id, $newer]).'"', false);
    }

    public function test_boards_are_listed_with_their_active_card_counts(): void
    {
        $membership = Membership::factory()->admin()->create();
        $board = Board::factory()->for($membership->client)->create(['name' => 'Website']);
        $swimlane = Swimlane::factory()->for($board)->create();
        Card::factory()->count(2)->for($swimlane)->create();
        Card::factory()->for($swimlane)->archived()->create();
        Card::factory()->for(Swimlane::factory()->archived()->for($board))->create();

        $this->actingAs($membership->user)->get(route('client.home', $membership->client))
            ->assertSeeInOrder(['Boards', 'Website', '2 cards'])
            ->assertSee('2 cards')
            ->assertSee('On 1 board');
    }

    public function test_a_client_without_boards_is_offered_to_create_one(): void
    {
        $membership = Membership::factory()->admin()->create();

        $this->actingAs($membership->user)->get(route('client.home', $membership->client))
            ->assertSee('Start with a board')
            ->assertSee('Nothing is assigned to you.')
            ->assertSee('Nothing is overdue.')
            ->assertSee('No moves yet.')
            ->assertDontSee('Sample data');
    }

    public function test_the_team_card_lists_people_with_administrators_first_and_counts_invitations(): void
    {
        $client = Client::factory()->create();
        $member = Membership::factory()->for($client)->for(User::factory()->state(['name' => 'Aisha Patel']))->create();
        Membership::factory()->admin()->for($client)->for(User::factory()->state(['name' => 'Zanele Admin']))->create();
        Invitation::factory()->for($client)->create();

        $this->actingAs($member->user)->get(route('client.home', $client))
            ->assertSeeInOrder(['Team', '2 people · 1 invited', 'Zanele Admin', 'Administrator', 'Aisha Patel'])
            ->assertDontSee('href="'.route('client.members.index', $client).'"', false);
    }

    public function test_a_client_with_no_members_says_so_on_the_team_card(): void
    {
        $client = Client::factory()->create();

        $this->actingAs(User::factory()->platformAdmin()->create())->get(route('client.home', $client))
            ->assertSee('0 people')
            ->assertSee('No one has joined yet.');
    }

    public function test_administrators_get_a_manage_link_on_the_team_card(): void
    {
        $admin = Membership::factory()->admin()->create();

        $this->actingAs($admin->user)->get(route('client.home', $admin->client))
            ->assertSee('Manage');
    }

    public function test_the_top_bar_greets_the_user_in_the_client(): void
    {
        $client = Client::factory()->create(['name' => 'Acme Design']);
        $membership = Membership::factory()->for($client)->for(User::factory()->state(['name' => 'Nomvula Khumalo']))->create();

        $header = $this->homeFor($membership->user, $client)->querySelector('header');

        $this->assertStringContainsString('Nomvula Khumalo', $header->textContent);
        $this->assertStringContainsString('Welcome back to Acme Design', $header->textContent);
    }

    public function test_the_sidebar_shows_the_client_marks_overview_current_and_offers_a_switch(): void
    {
        $client = Client::factory()->create(['name' => 'Acme Design']);
        $membership = Membership::factory()->for($client)->create();

        $sidebar = $this->homeFor($membership->user, $client)->getElementById('app-sidebar');
        $current = $sidebar->querySelectorAll('[aria-current="page"]');

        $this->assertStringContainsString('Acme Design', $sidebar->textContent);
        $this->assertCount(1, $current);
        $this->assertSame(route('client.home', $client), $current->item(0)->getAttribute('href'));
        $this->assertNotNull($sidebar->querySelector('a[href="'.route('dashboard').'"]'));
    }

    public function test_members_see_planned_items_as_dimmed_and_no_members_link(): void
    {
        $membership = Membership::factory()->create();

        $nav = $this->homeFor($membership->user, $membership->client)->querySelector('#app-sidebar nav');
        $links = array_map(fn ($link): string => trim($link->textContent), iterator_to_array($nav->querySelectorAll('ul a')));
        $planned = array_map(fn ($item): string => trim($item->textContent), iterator_to_array($nav->querySelectorAll('[aria-disabled="true"]')));

        // Reports show only to people who may open one (ADR-32).
        $this->assertSame(['Overview', 'Boards', 'My tasks', 'Calendar', 'Support'], $links);
        $this->assertSame(['Settings'], $planned);
    }

    public function test_client_administrators_get_a_members_link(): void
    {
        $membership = Membership::factory()->admin()->create();

        $nav = $this->homeFor($membership->user, $membership->client)->querySelector('#app-sidebar nav');

        $this->assertNotNull($nav->querySelector('a[href="'.route('client.members.index', $membership->client).'"]'));
    }

    public function test_the_sidebar_shows_the_signed_in_user_with_a_sign_out_button(): void
    {
        $membership = Membership::factory()->for(User::factory()->state(['name' => 'Nomvula Khumalo', 'email' => 'nomvula@example.com']))->create();

        $sidebar = $this->homeFor($membership->user, $membership->client)->getElementById('app-sidebar');
        $signOut = $sidebar->querySelector('form[method="POST"]');

        $this->assertStringContainsString('nomvula@example.com', $sidebar->textContent);
        $this->assertSame(route('logout'), $signOut->getAttribute('action'));
    }
}
