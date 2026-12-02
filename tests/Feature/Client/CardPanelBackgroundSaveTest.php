<?php

namespace Tests\Feature\Client;

use App\Enums\ActivityType;
use App\Models\Board;
use App\Models\Card;
use App\Models\ChecklistItem;
use App\Models\Client;
use App\Models\Label;
use App\Models\Membership;
use App\Models\Swimlane;
use App\Models\User;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Labels and checklist changes saved from the card drawer in the background: JSON answers, and the drawer
 * parts app.js swaps in afterwards.
 */
class CardPanelBackgroundSaveTest extends TestCase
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
        $this->card = Card::factory()->for(Swimlane::factory()->for($this->board))->create(['title' => 'Write brief']);
        $this->member = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;
    }

    public function test_saving_labels_answers_json_and_records_the_change(): void
    {
        $label = Label::factory()->for($this->board)->create(['name' => 'Urgent']);

        $this->actingAs($this->member)
            ->putJson(route('client.boards.cards.labels.update', [$this->client, $this->board, $this->card]), ['label_ids' => [$label->id]])
            ->assertOk()
            ->assertExactJson(['status' => 'Saved the labels.']);

        $this->assertSame([$label->id], $this->card->labels()->pluck('labels.id')->all());
        $this->assertSame(ActivityType::LabelAdded, $this->card->activities()->sole()->type);
    }

    public function test_a_label_from_another_board_answers_422_with_the_message(): void
    {
        $this->actingAs($this->member)
            ->putJson(route('client.boards.cards.labels.update', [$this->client, $this->board, $this->card]), ['label_ids' => [Label::factory()->create()->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['label_ids' => 'Cards can only use labels from their own board.']);
    }

    public function test_checklist_changes_answer_json(): void
    {
        $this->actingAs($this->member)
            ->postJson(route('client.boards.cards.checklist.store', [$this->client, $this->board, $this->card]), ['body' => 'Draft'])
            ->assertExactJson(['status' => 'Added to the checklist.']);
        $first = ChecklistItem::sole();
        $second = ChecklistItem::factory()->for($this->card)->create(['position' => $first->position + 1024]);

        $this->actingAs($this->member)
            ->patchJson(route('client.boards.cards.checklist.update', [$this->client, $this->board, $this->card, $first]), ['completed' => 1])
            ->assertExactJson(['status' => 'Ticked.']);
        $this->assertTrue($first->fresh()->isCompleted());

        $this->actingAs($this->member)
            ->patchJson(route('client.boards.cards.checklist.move', [$this->client, $this->board, $this->card, $second]), ['direction' => 'up'])
            ->assertExactJson(['status' => 'Moved up.']);
        $this->assertSame([$second->id, $first->id], $this->card->checklistItems()->pluck('id')->all());

        $this->actingAs($this->member)
            ->deleteJson(route('client.boards.cards.checklist.destroy', [$this->client, $this->board, $this->card, $first]))
            ->assertExactJson(['status' => 'Removed from the checklist.']);
        $this->assertSame([$second->id], $this->card->checklistItems()->pluck('id')->all());
    }

    public function test_an_empty_checklist_item_answers_422(): void
    {
        $this->actingAs($this->member)
            ->postJson(route('client.boards.cards.checklist.store', [$this->client, $this->board, $this->card]), ['body' => '  '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('body');

        $this->assertSame(0, ChecklistItem::count());
    }

    public function test_forms_without_javascript_still_redirect_back_to_the_card(): void
    {
        $this->actingAs($this->member)
            ->post(route('client.boards.cards.checklist.store', [$this->client, $this->board, $this->card]), ['body' => 'Draft'])
            ->assertRedirect(route('client.boards.cards.show', [$this->client, $this->board, $this->card]).'#checklist')
            ->assertSessionHas('status', 'Added to the checklist.');
    }

    public function test_the_edit_tab_shows_icons_for_a_description_and_a_due_date(): void
    {
        $editTab = function (): Element {
            $response = $this->actingAs($this->member)->get(route('client.cards.panel', [$this->client, $this->card]))->assertOk();

            return HTMLDocument::createFromString('<!doctype html><body>'.$response->getContent(), LIBXML_NOERROR)->querySelector('#card-tabs-tab-0');
        };

        $this->card->forceFill(['description' => null, 'due_on' => null])->save();
        $plain = $editTab();
        $this->assertSame('Edit', trim($plain->textContent));
        $this->assertNull($plain->querySelector('[data-tab-icon]'));

        $this->travelTo('2026-11-27 10:00:00');
        $this->card->forceFill(['description' => '<p>Two pages.</p>', 'due_on' => '2026-11-20'])->save();

        $marked = $editTab();
        $this->assertNotNull($marked->querySelector('[data-tab-icon="description"]'));
        $this->assertStringContainsString('text-danger', $marked->querySelector('[data-tab-icon="due-date"]')->getAttribute('class'));
        $this->assertSame('Edit , has a description , due 20 Nov 2026 (overdue)', preg_replace('/\s+/', ' ', trim($marked->textContent)));

        $this->card->forceFill(['due_on' => '2026-12-01'])->save();
        $this->assertStringNotContainsString('text-danger', $editTab()->querySelector('[data-tab-icon="due-date"]')->getAttribute('class'));
    }

    public function test_the_drawer_marks_the_parts_to_refresh_and_carries_the_updated_card_face(): void
    {
        $label = Label::factory()->for($this->board)->create(['name' => 'Urgent']);
        $this->card->labels()->attach($label, ['client_id' => $this->client->id]);
        ChecklistItem::factory()->for($this->card)->create(['completed_at' => now()]);
        ChecklistItem::factory()->for($this->card)->create(['position' => 4096]);

        $response = $this->actingAs($this->member)->get(route('client.cards.panel', [$this->client, $this->card]))->assertOk();
        $page = HTMLDocument::createFromString('<!doctype html><body>'.$response->getContent(), LIBXML_NOERROR);

        $this->assertSame((string) $this->card->number, $page->querySelector('[data-card-panel]')->getAttribute('data-card-panel-id'));
        $this->assertSame($this->card->id, $page->querySelector('[data-card-panel]')->getAttribute('data-card-uuid'));
        foreach (['checklist', 'labels', 'logs'] as $section) {
            $this->assertNotNull($page->querySelector('[data-panel-section="'.$section.'"]'), "Missing section {$section}.");
        }

        $this->assertNull($page->querySelector('[data-panel-section="labels"]')->closest('[role="tabpanel"]'), 'The sidebar must sit beside the tabs, not inside one.');
        $this->assertNotNull($page->querySelector('[data-panel-section="checklist"]')->closest('[role="tabpanel"]'));

        $labelsForm = $page->querySelector('[data-panel-section="labels"] form');
        $this->assertTrue($labelsForm->hasAttribute('data-panel-ajax') && $labelsForm->hasAttribute('data-auto-submit'));
        $this->assertNotNull($labelsForm->querySelector('noscript'));
        $checklistForms = $page->querySelectorAll('[data-panel-section="checklist"] form');
        $this->assertCount(7, $checklistForms);
        foreach ($checklistForms as $form) {
            $this->assertTrue($form->hasAttribute('data-panel-ajax'));
        }

        $checklistCount = $page->querySelector('[role="tab"] [data-tab-count="checklist"]');
        $this->assertFalse($checklistCount->hasAttribute('hidden'));
        $this->assertSame('1/2, 1 of 2 done', trim($checklistCount->textContent));

        $face = $page->querySelector('template[data-card-face-template]')->innerHTML;
        $this->assertStringContainsString('Write brief', $face);
        $this->assertStringContainsString('Urgent', $face);
        $this->assertStringContainsString('1/2', $face);
    }
}
