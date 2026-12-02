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
use Tests\TestCase;

/**
 * The board page markup that drag and drop relies on (ADR-8). Dragging itself is checked in a real browser
 * before release, because feature tests can't drag.
 */
class BoardDragAndDropTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Board $board;

    private Swimlane $swimlane;

    private Card $card;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->create();
        $this->board = Board::factory()->for($this->client)->create();
        $this->swimlane = Swimlane::factory()->for($this->board)->create(['name' => 'To do']);
        $this->card = Card::factory()->for($this->swimlane)->create(['title' => 'Write brief']);
        $this->member = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;
    }

    private function boardPage(?User $user = null): HTMLDocument
    {
        $response = $this->actingAs($user ?? $this->member)->get(route('client.boards.show', [$this->client, $this->board]))->assertOk();

        return HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
    }

    public function test_an_editable_board_carries_everything_drag_and_drop_needs(): void
    {
        $this->board->admins()->attach($this->member, ['client_id' => $this->client->id]);
        $page = $this->boardPage();

        $this->assertNotNull($page->querySelector('[data-board][data-board-editable]'));
        $this->assertNotEmpty($page->querySelector('meta[name="csrf-token"]')->getAttribute('content'));
        $this->assertNotNull($page->querySelector('[data-board-error][hidden]'));

        $swimlane = $page->querySelector('[data-swimlane="'.$this->swimlane->id.'"]');
        $this->assertSame(route('client.boards.swimlanes.move', [$this->client, $this->board, $this->swimlane]), $swimlane->getAttribute('data-move-url'));
        $this->assertNotNull($swimlane->querySelector('[data-swimlane-handle]'));
        $this->assertNotNull($swimlane->querySelector('[data-cards="'.$this->swimlane->id.'"]'));
        $this->assertSame('1', trim($swimlane->querySelector('[data-card-count]')->textContent));

        $card = $page->querySelector('[data-card="'.$this->card->id.'"]');
        $this->assertSame(route('client.boards.cards.move', [$this->client, $this->board, $this->card]), $card->getAttribute('data-move-url'));
        $this->assertSame('Write brief', trim($card->querySelector('[data-card-title]')->textContent));
    }

    public function test_a_member_who_does_not_administer_the_board_drags_cards_but_not_swimlanes(): void
    {
        $page = $this->boardPage();

        $this->assertNotNull($page->querySelector('[data-board][data-board-editable]'));
        $this->assertNotNull($page->querySelector('[data-card="'.$this->card->id.'"][data-move-url]'));
        $this->assertNull($page->querySelector('[data-swimlane-handle]'));
        $this->assertStringNotContainsString('Options for To do', $page->body->textContent);
        $this->assertStringNotContainsString('Add swimlane', $page->body->textContent);
    }

    public function test_an_archived_board_has_no_drag_and_drop(): void
    {
        $this->board->forceFill(['archived_at' => now()])->save();

        $page = $this->boardPage();

        $this->assertNull($page->querySelector('[data-board-editable]'));
        $this->assertNull($page->querySelector('[data-swimlane-handle]'));
        $this->assertNull($page->querySelector('[data-card][data-move-url]'));
    }
}
