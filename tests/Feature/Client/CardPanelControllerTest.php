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
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Opening a card's drawer without leaving the page: the drawer endpoint, the links and container app.js
 * uses, and sending people back to the page they were on after a change.
 */
class CardPanelControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Board $board;

    private Card $card;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->create(['slug' => 'acme']);
        $this->board = Board::factory()->for($this->client)->create();
        $this->card = Card::factory()->for(Swimlane::factory()->for($this->board))->create(['title' => 'Write brief', 'description' => null]);
        $this->member = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;
    }

    public function test_the_drawer_endpoint_returns_only_the_drawer(): void
    {
        $response = $this->actingAs($this->member)->get(route('client.cards.panel', [$this->client, $this->card]));

        $response->assertOk()
            ->assertSee('role="dialog"', false)
            ->assertSee('value="Write brief"', false)
            ->assertSee('data-card-panel-backdrop', false)
            ->assertDontSee('<html', false)
            ->assertDontSee('id="app-sidebar"', false);
    }

    /**
     * Three swimlanes with the card in the middle one.
     *
     * @return array{Swimlane, Swimlane, Swimlane}
     */
    private function threeSwimlanesWithCardInDoing(): array
    {
        $this->card->swimlane->update(['name' => 'Doing']);
        $this->card->swimlane->forceFill(['position' => 2048])->save();
        $todo = Swimlane::factory()->for($this->board)->create(['name' => 'To do', 'position' => 1024]);
        $done = Swimlane::factory()->for($this->board)->create(['name' => 'Done', 'position' => 3072]);
        Card::factory()->for($done)->create(['position' => 1024]);

        return [$todo, $this->card->swimlane, $done];
    }

    private function drawer(): HTMLDocument
    {
        return HTMLDocument::createFromString(
            $this->actingAs($this->member)->get(route('client.cards.panel', [$this->client, $this->card]))->assertOk()->getContent(),
            LIBXML_NOERROR,
        );
    }

    public function test_the_drawer_shows_the_cards_place_across_the_swimlanes(): void
    {
        [$todo, $doing, $done] = $this->threeSwimlanesWithCardInDoing();

        $progress = $this->drawer()->querySelector('[data-card-progress]');
        $lanes = array_map(fn ($lane): string => $lane->getAttribute('data-progress-lane'), iterator_to_array($progress->querySelectorAll('[data-progress-lane]')));
        $current = $progress->querySelectorAll('[aria-current="step"]');

        $this->assertSame([$todo->id, $doing->id, $done->id], $lanes);
        $this->assertCount(1, $current);
        $this->assertSame($doing->id, $current->item(0)->closest('[data-progress-lane]')->getAttribute('data-progress-lane'));
        $this->assertStringContainsString('calc((100% - 1rem) * 0.5)', $progress->innerHTML);
    }

    public function test_clicking_a_node_moves_the_card_to_the_bottom_of_that_swimlane(): void
    {
        [, , $done] = $this->threeSwimlanesWithCardInDoing();
        $form = $this->drawer()->querySelector('[data-progress-lane="'.$done->id.'"] form');

        $fields = [];
        foreach ($form->querySelectorAll('input') as $input) {
            $fields[$input->getAttribute('name')] = $input->getAttribute('value');
        }

        $this->assertSame(route('client.boards.cards.move', [$this->client, $this->board, $this->card]), $form->getAttribute('action'));
        $this->assertSame(['_token', '_method', 'swimlane_id', 'position'], array_keys($fields));
        $this->assertSame('PATCH', $fields['_method']);
        $this->assertSame('bottom', $fields['position']);

        $this->actingAs($this->member)->post($form->getAttribute('action'), $fields);

        $this->card->refresh();
        $this->assertSame($done->id, $this->card->swimlane_id);
        $this->assertSame(2048, $this->card->position);
    }

    public function test_the_current_swimlane_is_not_a_button_and_read_only_boards_have_no_buttons(): void
    {
        [, $doing] = $this->threeSwimlanesWithCardInDoing();

        $this->assertNull($this->drawer()->querySelector('[data-progress-lane="'.$doing->id.'"] form'));

        $this->board->forceFill(['archived_at' => now()])->save();
        $progress = $this->drawer()->querySelector('[data-card-progress]');

        $this->assertNotNull($progress);
        $this->assertCount(0, $progress->querySelectorAll('form'));
    }

    public function test_a_board_with_one_swimlane_shows_no_progress_line(): void
    {
        $this->assertNull($this->drawer()->querySelector('[data-card-progress]'));
    }

    public function test_an_archived_board_gives_a_read_only_drawer(): void
    {
        $this->board->forceFill(['archived_at' => now()])->save();

        $this->actingAs($this->member)->get(route('client.cards.panel', [$this->client, $this->card]))
            ->assertOk()
            ->assertDontSee('Save card')
            ->assertSee('No description.');
    }

    public function test_card_links_on_the_board_my_tasks_and_overview_carry_the_card_id(): void
    {
        $this->card->assignees()->attach($this->member->id, ['client_id' => $this->client->id]);
        $marker = 'data-card-id="'.$this->card->number.'"';

        $this->actingAs($this->member)->get(route('client.boards.show', [$this->client, $this->board]))->assertSee($marker, false);
        $this->actingAs($this->member)->get(route('client.my-tasks', $this->client))->assertSee($marker, false);
        $this->actingAs($this->member)->get(route('client.home', $this->client))->assertSee($marker, false);
    }

    public function test_client_pages_have_the_drawer_container_and_other_pages_do_not(): void
    {
        $page = HTMLDocument::createFromString(
            $this->actingAs($this->member)->get(route('client.my-tasks', $this->client))->getContent(),
            LIBXML_NOERROR,
        );

        $this->assertSame(route('client.home', $this->client).'/cards', $page->querySelector('[data-card-panel-root]')->getAttribute('data-card-panel-base'));
        $this->actingAs($this->member)->get(route('account.edit'))->assertDontSee('data-card-panel-root', false);
    }

    public function test_a_change_in_the_drawer_returns_to_the_page_the_user_was_on(): void
    {
        $returnTo = '/acme/my-tasks?card='.$this->card->id;

        $this->actingAs($this->member)
            ->patch(route('client.boards.cards.update', [$this->client, $this->board, $this->card]), ['title' => 'Renamed', 'return_to' => $returnTo])
            ->assertRedirect(url($returnTo));

        $this->actingAs($this->member)
            ->post(route('client.boards.cards.comments.store', [$this->client, $this->board, $this->card]), ['body' => 'Hi', 'return_to' => $returnTo])
            ->assertRedirect(url($returnTo).'#comments');
    }

    public function test_archiving_from_the_drawer_returns_to_the_page_without_the_drawer(): void
    {
        $this->board->admins()->attach($this->member, ['client_id' => $this->client->id]);

        $this->actingAs($this->member)
            ->post(route('client.boards.cards.archive', [$this->client, $this->board, $this->card]), ['return_to' => '/acme?card='.$this->card->id.'&tab=x'])
            ->assertRedirect(url('/acme?tab=x'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsafeReturnPaths(): array
    {
        return [
            'another site' => ['https://evil.example/acme'],
            'protocol-relative' => ['//evil.example/acme'],
            'another client' => ['/karoo/my-tasks'],
            'a look-alike slug' => ['/acme-evil/boards'],
            'a backslash' => ['/acme/\\evil.example'],
            'a double slash inside' => ['/acme//evil.example'],
        ];
    }

    #[DataProvider('unsafeReturnPaths')]
    public function test_return_paths_outside_this_client_are_ignored(string $returnTo): void
    {
        $this->actingAs($this->member)
            ->patch(route('client.boards.cards.update', [$this->client, $this->board, $this->card]), ['title' => 'Renamed', 'return_to' => $returnTo])
            ->assertRedirect(route('client.boards.cards.show', [$this->client, $this->board, $this->card]));
    }
}
