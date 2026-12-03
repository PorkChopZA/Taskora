<?php

namespace Tests\Feature\Client;

use App\Enums\ActivityType;
use App\Enums\CardPriority;
use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\Swimlane;
use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Card priority (ADR-20).
 */
class CardPriorityControllerTest extends TestCase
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

        $this->client = Client::factory()->onPlan(Plan::TEAM)->create();
        $this->board = Board::factory()->for($this->client)->create();
        $this->swimlane = Swimlane::factory()->for($this->board)->create(['name' => 'To do']);
        $this->card = Card::factory()->for($this->swimlane)->create(['title' => 'Write brief']);
        $this->member = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;
    }

    private function setPriority(string $priority, bool $json = true): TestResponse
    {
        $url = route('client.boards.cards.priority.update', [$this->client, $this->board, $this->card]);

        return $json
            ? $this->actingAs($this->member)->putJson($url, ['priority' => $priority])
            : $this->actingAs($this->member)->put($url, ['priority' => $priority]);
    }

    public function test_a_new_card_starts_at_medium(): void
    {
        $this->actingAs($this->member)->post(route('client.boards.swimlanes.cards.store', [$this->client, $this->board, $this->swimlane]), ['title' => 'Fresh']);

        $card = Card::query()->where('title', 'Fresh')->sole();
        $this->assertSame(CardPriority::Medium, $card->priority);
        $this->assertSame('medium', DB::table('cards')->where('id', $card->id)->value('priority'));
    }

    public function test_a_member_changes_the_priority_and_it_is_logged(): void
    {
        $this->setPriority('critical')->assertOk()->assertExactJson(['status' => 'Priority set to Critical.']);

        $this->assertSame(CardPriority::Critical, $this->card->fresh()->priority);
        $activity = $this->card->activities()->sole();
        $this->assertSame(ActivityType::PriorityChanged, $activity->type);
        $this->assertSame('changed the priority from Medium to Critical', $activity->description());
    }

    public function test_choosing_the_same_priority_logs_nothing(): void
    {
        $this->setPriority('medium')->assertOk();

        $this->assertSame(0, $this->card->activities()->count());
    }

    public function test_without_javascript_it_redirects_back_to_the_card(): void
    {
        $this->setPriority('low', json: false)
            ->assertRedirect(route('client.boards.cards.show', [$this->client, $this->board, $this->card]))
            ->assertSessionHas('status', 'Priority set to Low.');
    }

    public function test_only_the_four_levels_are_accepted(): void
    {
        $this->setPriority('urgent')->assertUnprocessable()->assertJsonValidationErrors('priority');

        $this->assertSame(CardPriority::Medium, $this->card->fresh()->priority);
    }

    public function test_archived_cards_and_boards_cannot_change(): void
    {
        $this->card->forceFill(['archived_at' => now()])->save();
        $this->setPriority('high')->assertNotFound();

        $this->card->forceFill(['archived_at' => null])->save();
        $this->board->forceFill(['archived_at' => now()])->save();
        $this->setPriority('high')->assertForbidden();

        $this->assertSame(CardPriority::Medium, $this->card->fresh()->priority);
    }

    public function test_the_drawer_has_the_priority_box_above_assigned_to(): void
    {
        $this->card->forceFill(['priority' => CardPriority::High])->save();

        $response = $this->actingAs($this->member)->get(route('client.cards.panel', [$this->client, $this->card]))->assertOk();
        $page = HTMLDocument::createFromString('<!doctype html><body>'.$response->getContent(), LIBXML_NOERROR);

        $box = $page->querySelector('[data-panel-section="priority"]');
        $this->assertSame('Assigned to', trim($box->nextElementSibling->querySelector('p')->textContent));
        $this->assertSame('high', $box->querySelector('#card-priority option[selected]')->getAttribute('value'));
        $this->assertSame(['Critical', 'High', 'Medium', 'Low'], array_map(fn ($option): string => trim($option->textContent), iterator_to_array($box->querySelectorAll('option'))));
        $form = $box->querySelector('form');
        $this->assertTrue($form->hasAttribute('data-panel-ajax') && $form->hasAttribute('data-auto-submit'));
        $this->assertStringContainsString('bg-yellow-100', $box->querySelector('.rounded-full')->getAttribute('class'));
    }

    public function test_lists_mark_every_priority_except_medium_with_a_dot(): void
    {
        $this->card->assignees()->attach($this->member, ['client_id' => $this->client->id]);
        $other = Card::factory()->for($this->swimlane)->create(['title' => 'Ordinary']);

        $this->card->forceFill(['priority' => CardPriority::Critical])->save();

        $board = $this->actingAs($this->member)->get(route('client.boards.show', [$this->client, $this->board]));
        $page = HTMLDocument::createFromString($board->getContent(), LIBXML_NOERROR);
        $dot = $page->querySelector('[data-card="'.$this->card->id.'"] [data-priority]');
        $this->assertSame('critical', $dot->getAttribute('data-priority'));
        $this->assertSame('Critical priority', $dot->getAttribute('title'));
        $this->assertStringContainsString('bg-red-300', $dot->getAttribute('class'));
        $this->assertSame('Critical priority', trim($dot->textContent));
        $this->assertStringNotContainsString('Critical', $page->querySelector('[data-card="'.$this->card->id.'"] [data-card-title]')->textContent);
        $this->assertNull($page->querySelector('[data-card="'.$other->id.'"] [data-priority]'));

        $this->actingAs($this->member)->get(route('client.my-tasks', $this->client))
            ->assertSee('data-priority="critical"', false);
        $this->actingAs($this->member)->get(route('client.calendar', $this->client))
            ->assertSee('data-priority="critical"', false);
    }

    public function test_the_migration_gives_existing_cards_medium(): void
    {
        $migration = require database_path('migrations/2026_11_28_190907_add_priority_to_cards_table.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('cards', 'priority'));
        $migration->up();

        $this->assertSame('medium', DB::table('cards')->where('id', $this->card->id)->value('priority'));
    }
}
