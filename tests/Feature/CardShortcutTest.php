<?php

namespace Tests\Feature;

use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The Card ID shortcut, /{card-id} (ADR-27).
 */
class CardShortcutTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Board $board;

    private Card $card;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->create(['slug' => 'acme']);
        $this->board = Board::factory()->for($this->client)->create();
        $this->card = Card::factory()->for(Swimlane::factory()->for($this->board))->create();
    }

    public function test_a_member_is_sent_to_the_card_page(): void
    {
        $member = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;

        $this->actingAs($member)->get("/{$this->card->number}")
            ->assertRedirect(route('client.boards.cards.show', [$this->client, $this->board, $this->card]));
    }

    public function test_a_platform_administrator_is_sent_to_any_card(): void
    {
        $this->actingAs(User::factory()->platformAdmin()->create())->get("/{$this->card->number}")
            ->assertRedirect(route('client.boards.cards.show', [$this->client, $this->board, $this->card]));
    }

    public function test_a_card_in_another_client_answers_404_like_an_unknown_number(): void
    {
        $outsider = Membership::factory()->for(Client::factory()->create(['slug' => 'other']))->create()->user;
        $unusedNumber = $this->card->number === Card::NUMBER_MAX ? Card::NUMBER_MIN : $this->card->number + 1;

        $this->actingAs($outsider)->get("/{$this->card->number}")->assertNotFound();
        $this->actingAs($outsider)->get("/{$unusedNumber}")->assertNotFound();
    }

    public function test_a_guest_signs_in_first(): void
    {
        $this->get("/{$this->card->number}")->assertRedirect(route('login'));
    }

    public function test_only_8_digit_numbers_are_card_ids(): void
    {
        $member = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;

        $this->actingAs($member)->get('/1234567')->assertNotFound();
        $this->actingAs($member)->get('/acme')->assertOk();
    }
}
