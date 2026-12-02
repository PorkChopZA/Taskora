<?php

namespace Tests\Feature\Client;

use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Tests\TestCase;

class MyTasksControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Swimlane $swimlane;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        Date::setTestNow('2026-11-27 10:00:00');
        $this->client = Client::factory()->create(['name' => 'Acme Design']);
        $this->swimlane = Swimlane::factory()->for(Board::factory()->for($this->client))->create();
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

    public function test_my_tasks_groups_my_cards_by_due_date(): void
    {
        $this->assignedCard(['title' => 'Late one', 'due_on' => '2026-11-20']);
        $this->assignedCard(['title' => 'This week', 'due_on' => '2026-11-30']);
        $this->assignedCard(['title' => 'Next month', 'due_on' => '2026-12-20']);
        $this->assignedCard(['title' => 'Whenever', 'due_on' => null]);

        $this->actingAs($this->member)->get(route('client.my-tasks', $this->client))
            ->assertOk()
            ->assertSee('4 cards assigned to you in Acme Design.')
            ->assertSeeInOrder(['Overdue (1)', 'Late one', 'Due this week (1)', 'This week', 'Later (1)', 'Next month', 'No due date (1)', 'Whenever']);
    }

    public function test_only_my_active_cards_in_this_client_are_listed(): void
    {
        $this->assignedCard(['title' => 'Mine']);
        $this->assignedCard(['title' => 'Archived card', 'archived_at' => now()]);
        $this->assignedCard(['title' => 'On archived board'], swimlane: Swimlane::factory()->for(Board::factory()->archived()->for($this->client))->create());
        $this->assignedCard(['title' => 'Someone elses'], Membership::factory()->for($this->client)->create()->user);
        $elsewhere = Membership::factory()->for($this->member)->create();
        $this->assignedCard(['title' => 'Other client card'], swimlane: Swimlane::factory()->for(Board::factory()->for($elsewhere->client))->create());

        $this->actingAs($this->member)->get(route('client.my-tasks', $this->client))
            ->assertSee('Mine')
            ->assertSee('1 card assigned to you')
            ->assertDontSee('Archived card')
            ->assertDontSee('On archived board')
            ->assertDontSee('Someone elses')
            ->assertDontSee('Other client card');
    }

    public function test_cards_in_their_boards_done_swimlane_are_left_out(): void
    {
        $board = $this->swimlane->board;
        $done = Swimlane::factory()->for($board)->create(['name' => 'Done']);
        $board->forceFill(['done_swimlane_id' => $done->id])->save();
        $this->assignedCard(['title' => 'Still open']);
        $this->assignedCard(['title' => 'Already finished'], swimlane: $done);
        $this->assignedCard(['title' => 'Done on a board without a Done swimlane'], swimlane: Swimlane::factory()->for(Board::factory()->for($this->client))->create(['name' => 'Done']));

        $this->actingAs($this->member)->get(route('client.my-tasks', $this->client))
            ->assertSee('2 cards assigned to you')
            ->assertSee('Still open')
            ->assertSee('Done on a board without a Done swimlane')
            ->assertDontSee('Already finished');
    }

    public function test_overdue_follows_my_time_zone(): void
    {
        Date::setTestNow('2026-11-27 23:30:00');
        $this->member->update(['timezone' => 'Africa/Johannesburg']);
        $this->assignedCard(['title' => 'Due on the 27th', 'due_on' => '2026-11-27']);

        $this->actingAs($this->member)->get(route('client.my-tasks', $this->client))->assertSee('Overdue (1)');
    }

    public function test_an_empty_list_explains_how_cards_get_here(): void
    {
        $this->actingAs($this->member)->get(route('client.my-tasks', $this->client))
            ->assertOk()
            ->assertSee('Nothing is assigned to you');
    }

    public function test_the_sidebar_marks_my_tasks_as_current(): void
    {
        $this->actingAs($this->member)->get(route('client.my-tasks', $this->client))
            ->assertSee('href="'.route('client.my-tasks', $this->client).'"'."\n        ".'class', false)
            ->assertSee('aria-current="page"', false);
    }
}
