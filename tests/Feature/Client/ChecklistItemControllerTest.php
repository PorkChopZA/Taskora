<?php

namespace Tests\Feature\Client;

use App\Enums\ActivityType;
use App\Models\Board;
use App\Models\Card;
use App\Models\ChecklistItem;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChecklistItemControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Board $board;

    private Card $card;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->create();
        $this->board = Board::factory()->for($this->client)->create();
        $this->card = Card::factory()->for(Swimlane::factory()->for($this->board))->create();
        $this->member = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;
    }

    public function test_a_member_adds_items_to_the_bottom_and_each_is_recorded(): void
    {
        foreach (['Draft outline', 'Write intro'] as $body) {
            $this->actingAs($this->member)
                ->post(route('client.boards.cards.checklist.store', [$this->client, $this->board, $this->card]), ['body' => $body])
                ->assertRedirect(route('client.boards.cards.show', [$this->client, $this->board, $this->card]).'#checklist');
        }

        $this->assertSame([['Draft outline', 1024], ['Write intro', 2048]], $this->card->checklistItems()->get()->map(fn ($item): array => [$item->body, $item->position])->all());
        $this->assertSame($this->client->id, ChecklistItem::first()->client_id);
        $this->assertSame(2, $this->card->activities()->where('type', ActivityType::ChecklistItemAdded)->count());
    }

    public function test_an_item_needs_text_of_at_most_300_characters(): void
    {
        $this->actingAs($this->member)->post(route('client.boards.cards.checklist.store', [$this->client, $this->board, $this->card]), ['body' => ' '])
            ->assertSessionHasErrorsIn('checklist', 'body');
        $this->actingAs($this->member)->post(route('client.boards.cards.checklist.store', [$this->client, $this->board, $this->card]), ['body' => str_repeat('a', 301)])
            ->assertSessionHasErrorsIn('checklist', 'body');

        $this->assertSame(0, ChecklistItem::count());
    }

    public function test_ticking_and_unticking_are_recorded_once_each(): void
    {
        $item = ChecklistItem::factory()->for($this->card)->create(['body' => 'Draft outline']);
        $url = route('client.boards.cards.checklist.update', [$this->client, $this->board, $this->card, $item]);

        $this->actingAs($this->member)->patch($url, ['completed' => '1'])->assertSessionHas('status', 'Ticked.');
        $this->actingAs($this->member)->patch($url, ['completed' => '1']);
        $this->assertTrue($item->fresh()->isCompleted());

        $this->actingAs($this->member)->patch($url, ['completed' => '0'])->assertSessionHas('status', 'Unticked.');
        $this->assertFalse($item->fresh()->isCompleted());

        $this->assertSame(
            [ActivityType::ChecklistItemChecked, ActivityType::ChecklistItemUnchecked],
            $this->card->activities()->orderBy('created_at')->orderBy('id')->pluck('type')->all(),
        );
    }

    public function test_removing_an_item_is_recorded(): void
    {
        $item = ChecklistItem::factory()->for($this->card)->create(['body' => 'Draft outline']);

        $this->actingAs($this->member)->delete(route('client.boards.cards.checklist.destroy', [$this->client, $this->board, $this->card, $item]))
            ->assertSessionHas('status', 'Removed from the checklist.');

        $this->assertModelMissing($item);
        $this->assertSame(['body' => 'Draft outline'], $this->card->activities()->sole()->data);
    }

    public function test_the_card_shows_progress_on_the_board_and_in_the_panel(): void
    {
        ChecklistItem::factory()->for($this->card)->completed()->create(['position' => 1024]);
        ChecklistItem::factory()->for($this->card)->create(['position' => 2048]);

        $this->actingAs($this->member)->get(route('client.boards.show', [$this->client, $this->board]))
            ->assertSee('title="Checklist: 1 of 2 done"', false);
        $this->actingAs($this->member)->get(route('client.boards.cards.show', [$this->client, $this->board, $this->card]))
            ->assertSee('1 of 2 done')
            ->assertSee('aria-valuenow="1"', false);
    }

    public function test_an_item_from_another_card_gets_404(): void
    {
        $elsewhere = ChecklistItem::factory()->for(Card::factory()->for($this->card->swimlane))->create();

        $this->actingAs($this->member)->patch(route('client.boards.cards.checklist.update', [$this->client, $this->board, $this->card, $elsewhere]), ['completed' => '1'])->assertNotFound();
        $this->actingAs($this->member)->delete(route('client.boards.cards.checklist.destroy', [$this->client, $this->board, $this->card, $elsewhere]))->assertNotFound();

        $this->assertFalse($elsewhere->fresh()->isCompleted());
    }

    public function test_archived_boards_are_read_only(): void
    {
        $this->board->forceFill(['archived_at' => now()])->save();

        $this->actingAs($this->member)->post(route('client.boards.cards.checklist.store', [$this->client, $this->board, $this->card]), ['body' => 'x'])->assertForbidden();
    }
}
