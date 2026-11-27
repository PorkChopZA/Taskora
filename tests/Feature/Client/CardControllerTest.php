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

class CardControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Board $board;

    private Swimlane $todo;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->create();
        $this->board = Board::factory()->for($this->client)->create();
        $this->todo = Swimlane::factory()->for($this->board)->create(['name' => 'To do', 'position' => 1024]);
        $this->member = Membership::factory()->for($this->client)->create()->user;
    }

    public function test_a_member_adds_a_card_to_the_bottom_of_a_swimlane(): void
    {
        Card::factory()->for($this->todo)->create(['position' => 2048]);

        $this->actingAs($this->member)
            ->post(route('client.boards.swimlanes.cards.store', [$this->client, $this->board, $this->todo]), ['title' => '  Write   the brief '])
            ->assertRedirect(route('client.boards.show', [$this->client, $this->board]))
            ->assertSessionHas('status', 'Added Write the brief to To do.');

        $card = Card::query()->where('title', 'Write the brief')->sole();
        $this->assertSame(3072, $card->position);
        $this->assertSame($this->board->id, $card->board_id);
        $this->assertSame($this->client->id, $card->client_id);
        $this->assertTrue($card->creator->is($this->member));
    }

    public function test_a_card_needs_a_title_of_at_most_200_characters(): void
    {
        $this->actingAs($this->member)->post(route('client.boards.swimlanes.cards.store', [$this->client, $this->board, $this->todo]), ['title' => ''])
            ->assertSessionHasErrors(['title' => 'The title field is required.']);
        $this->actingAs($this->member)->post(route('client.boards.swimlanes.cards.store', [$this->client, $this->board, $this->todo]), ['title' => str_repeat('a', 201)])
            ->assertSessionHasErrors('title');

        $this->assertSame(0, Card::count());
    }

    public function test_cards_cannot_be_added_to_an_archived_swimlane(): void
    {
        $archived = Swimlane::factory()->for($this->board)->archived()->create();

        $this->actingAs($this->member)->post(route('client.boards.swimlanes.cards.store', [$this->client, $this->board, $archived]), ['title' => 'Card'])
            ->assertNotFound();
    }

    public function test_the_board_shows_swimlanes_and_cards_in_order_and_hides_archived_cards(): void
    {
        $done = Swimlane::factory()->for($this->board)->create(['name' => 'Done', 'position' => 2048]);
        Card::factory()->for($this->todo)->create(['title' => 'Second task', 'position' => 2048]);
        Card::factory()->for($this->todo)->create(['title' => 'First task', 'position' => 1024]);
        Card::factory()->for($done)->create(['title' => 'Shipped', 'position' => 1024]);
        Card::factory()->for($this->todo)->archived()->create(['title' => 'Old idea']);

        $this->actingAs($this->member)->get(route('client.boards.show', [$this->client, $this->board]))
            ->assertOk()
            ->assertSeeInOrder(['To do', 'First task', 'Second task', 'Done', 'Shipped', 'Archived cards', 'Old idea']);
    }

    public function test_opening_a_card_shows_its_panel_over_the_board(): void
    {
        $card = Card::factory()->for($this->todo)->create(['title' => 'Write the brief', 'description' => 'Two pages.', 'due_on' => '2026-12-15']);

        $this->actingAs($this->member)->get(route('client.boards.cards.show', [$this->client, $this->board, $card]))
            ->assertOk()
            ->assertSee('role="dialog"', false)
            ->assertSee('value="Write the brief"', false)
            ->assertSee('Two pages.')
            ->assertSee('value="2026-12-15"', false)
            ->assertSee('Move card');
    }

    public function test_a_member_edits_a_cards_title_description_and_due_date(): void
    {
        $card = Card::factory()->for($this->todo)->create(['title' => 'Old', 'description' => 'Old text', 'due_on' => null]);

        $this->actingAs($this->member)
            ->patch(route('client.boards.cards.update', [$this->client, $this->board, $card]), [
                'title' => 'Write the brief',
                'description' => '  Two pages.  ',
                'due_on' => '2026-12-15',
            ])
            ->assertRedirect(route('client.boards.cards.show', [$this->client, $this->board, $card]))
            ->assertSessionHas('status', 'Saved Write the brief.');

        $card->refresh();
        $this->assertSame('Write the brief', $card->title);
        $this->assertSame('<p>Two pages.</p>', $card->description);
        $this->assertSame('2026-12-15', $card->due_on->format('Y-m-d'));
    }

    public function test_clearing_the_description_and_due_date_stores_null(): void
    {
        $card = Card::factory()->for($this->todo)->create(['description' => 'Text', 'due_on' => '2026-12-15']);

        $this->actingAs($this->member)->patch(route('client.boards.cards.update', [$this->client, $this->board, $card]), ['title' => 'Card', 'description' => '', 'due_on' => '']);

        $card->refresh();
        $this->assertNull($card->description);
        $this->assertNull($card->due_on);
    }

    public function test_an_invalid_due_date_is_rejected(): void
    {
        $card = Card::factory()->for($this->todo)->create();

        $this->actingAs($this->member)->patch(route('client.boards.cards.update', [$this->client, $this->board, $card]), ['title' => 'Card', 'due_on' => '15/12/2026'])
            ->assertSessionHasErrors(['due_on' => 'Enter the due date as a date, for example 2026-12-31.']);
    }

    public function test_an_overdue_card_is_marked_on_the_board(): void
    {
        Date::setTestNow('2026-11-27 10:00:00');
        Card::factory()->for($this->todo)->create(['title' => 'Late', 'due_on' => '2026-11-26']);

        $this->actingAs($this->member)->get(route('client.boards.show', [$this->client, $this->board]))
            ->assertSee('(overdue)');
    }

    public function test_an_archived_board_shows_cards_read_only(): void
    {
        $card = Card::factory()->for($this->todo)->create(['title' => 'Read me', 'description' => 'Details.']);
        $this->board->forceFill(['archived_at' => now()])->save();

        $this->actingAs($this->member)->get(route('client.boards.cards.show', [$this->client, $this->board, $card]))
            ->assertOk()
            ->assertSee('Details.')
            ->assertDontSee('Save card')
            ->assertDontSee('Add a card');
        $this->actingAs($this->member)->patch(route('client.boards.cards.update', [$this->client, $this->board, $card]), ['title' => 'Changed'])->assertForbidden();

        $this->assertSame('Read me', $card->fresh()->title);
    }

    public function test_a_card_from_another_board_gets_404(): void
    {
        $elsewhere = Card::factory()->for(Swimlane::factory()->for(Board::factory()->for($this->client)))->create(['title' => 'Other']);

        $this->actingAs($this->member)->get(route('client.boards.cards.show', [$this->client, $this->board, $elsewhere]))->assertNotFound();
        $this->actingAs($this->member)->patch(route('client.boards.cards.update', [$this->client, $this->board, $elsewhere]), ['title' => 'Hacked'])->assertNotFound();

        $this->assertSame('Other', $elsewhere->fresh()->title);
    }
}
