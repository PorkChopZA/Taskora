<?php

namespace Tests\Feature\Client;

use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Members see and work on only the boards they have been given access to (ADR-30), on every page that shows
 * boards or cards. Client administrators see every board.
 */
class BoardAccessTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Board $open;

    private Board $hidden;

    private Card $openCard;

    private Card $hiddenCard;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        Date::setTestNow('2026-11-27 10:00:00');
        Mail::fake();
        $this->client = Client::factory()->onPlan(Plan::TEAM)->create(['name' => 'Acme Design', 'slug' => 'acme']);
        $this->open = Board::factory()->for($this->client)->create(['name' => 'Website relaunch']);
        $this->hidden = Board::factory()->for($this->client)->create(['name' => 'Payroll secrets']);
        $this->member = Membership::factory()->for($this->client)->onBoards($this->open)->create()->user;
        $this->openCard = Card::factory()->for(Swimlane::factory()->for($this->open))->create(['title' => 'Homepage copy', 'due_on' => '2026-11-20']);
        $this->hiddenCard = Card::factory()->for(Swimlane::factory()->for($this->hidden))->create(['title' => 'Salary review', 'due_on' => '2026-11-20']);

        // An assignment left over from before access was limited (ADR-30 keeps such rows).
        foreach ([$this->openCard, $this->hiddenCard] as $card) {
            $card->assignees()->attach($this->member, ['client_id' => $this->client->id]);
        }
    }

    public function test_a_member_sees_only_their_boards_and_cards_on_every_page(): void
    {
        $pages = [
            route('client.boards.index', $this->client),
            route('client.home', $this->client),
            route('client.my-tasks', $this->client),
            route('client.calendar', [$this->client, 'month' => '2026-11']),
            route('client.incoming-cards', $this->client),
        ];

        foreach ($pages as $page) {
            $this->actingAs($this->member)->get($page)
                ->assertOk()
                ->assertDontSee('Payroll secrets')
                ->assertDontSee('Salary review');
        }

        $this->actingAs($this->member)->get(route('client.boards.index', $this->client))->assertSee('Website relaunch');
        $this->actingAs($this->member)->get(route('client.my-tasks', $this->client))->assertSee('Homepage copy')->assertSee('1 card assigned to you');
    }

    public function test_a_client_administrator_sees_every_board(): void
    {
        $admin = Membership::factory()->for($this->client)->admin()->create()->user;

        $this->actingAs($admin)->get(route('client.boards.index', $this->client))
            ->assertSee('Website relaunch')
            ->assertSee('Payroll secrets');
        $this->actingAs($admin)->get(route('client.home', $this->client))->assertSee('Salary review');
    }

    public function test_a_member_cannot_open_or_change_a_board_they_have_no_access_to(): void
    {
        $this->actingAs($this->member)->get(route('client.boards.show', [$this->client, $this->hidden]))->assertForbidden();
        $this->actingAs($this->member)->get(route('client.boards.cards.show', [$this->client, $this->hidden, $this->hiddenCard]))->assertForbidden();
        $this->actingAs($this->member)->get(route('client.cards.panel', [$this->client, $this->hiddenCard]))->assertForbidden();
        $this->actingAs($this->member)
            ->patch(route('client.boards.cards.update', [$this->client, $this->hidden, $this->hiddenCard]), ['title' => 'Changed'])
            ->assertForbidden();
        $this->actingAs($this->member)
            ->post(route('client.boards.cards.comments.store', [$this->client, $this->hidden, $this->hiddenCard]), ['body' => 'Hello'])
            ->assertForbidden();
        $this->actingAs($this->member)
            ->post(route('client.boards.cards.followers.store', [$this->client, $this->hidden, $this->hiddenCard]))
            ->assertForbidden();

        $this->assertSame('Salary review', $this->hiddenCard->fresh()->title);
    }

    public function test_the_card_id_shortcut_answers_404_for_a_board_the_member_cannot_see(): void
    {
        $this->actingAs($this->member)->get('/'.$this->hiddenCard->number)->assertNotFound();
        $this->actingAs($this->member)->get('/'.$this->openCard->number)->assertRedirect();
    }

    public function test_a_member_without_any_boards_is_told_an_administrator_has_to_give_access(): void
    {
        $newcomer = Membership::factory()->for($this->client)->create()->user;

        $this->actingAs($newcomer)->get(route('client.boards.index', $this->client))
            ->assertSee('No boards to show')
            ->assertSee('You only see the boards an administrator of Acme Design has given you access to.')
            ->assertDontSee('Website relaunch');
        $this->actingAs($newcomer)->get(route('client.home', $this->client))
            ->assertSee('No boards to show yet')
            ->assertDontSee('Create a board');
    }

    public function test_only_people_who_can_see_the_board_can_be_assigned_or_added_as_followers(): void
    {
        $colleague = Membership::factory()->for($this->client)->for(User::factory()->state(['name' => 'Sipho Nkosi']))->create()->user;
        $admin = Membership::factory()->for($this->client)->admin()->for(User::factory()->state(['name' => 'Zanele Admin']))->create()->user;

        $this->actingAs($this->member)
            ->post(route('client.boards.cards.assignees.store', [$this->client, $this->open, $this->openCard]), ['user_id' => $colleague->id])
            ->assertSessionHasErrors(['user_id' => "Sipho Nkosi doesn't have access to Website relaunch."]);
        $this->actingAs($this->member)
            ->post(route('client.boards.cards.followers.store', [$this->client, $this->open, $this->openCard]), ['follower_id' => $colleague->id])
            ->assertSessionHasErrors(['follower_id' => "Sipho Nkosi doesn't have access to Website relaunch."]);
        $this->actingAs($this->member)
            ->post(route('client.boards.cards.assignees.store', [$this->client, $this->open, $this->openCard]), ['user_id' => $admin->id])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->member)->get(route('client.cards.panel', [$this->client, $this->openCard]))
            ->assertOk()
            ->assertSee('Zanele Admin')
            ->assertDontSee('Sipho Nkosi');
    }
}
