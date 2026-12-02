<?php

namespace Tests\Feature\Client;

use App\Enums\ActivityType;
use App\Models\Board;
use App\Models\Card;
use App\Models\ChecklistItem;
use App\Models\ChecklistTemplate;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Swimlane;
use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Adding a checklist template to a card (ADR-19).
 */
class CardChecklistTemplateControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Board $board;

    private Card $card;

    private User $member;

    private ChecklistTemplate $template;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->create();
        $this->board = Board::factory()->for($this->client)->create();
        $this->card = Card::factory()->for(Swimlane::factory()->for($this->board))->create();
        $this->member = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;
        $this->template = ChecklistTemplate::factory()->for($this->client)->withItems(['Tag', 'Deploy', 'Announce'])->create(['name' => 'Release']);
    }

    private function apply(string $templateId, bool $json = true): TestResponse
    {
        $url = route('client.boards.cards.checklist-template.store', [$this->client, $this->board, $this->card]);

        return $json
            ? $this->actingAs($this->member)->postJson($url, ['checklist_template_id' => $templateId])
            : $this->actingAs($this->member)->post($url, ['checklist_template_id' => $templateId]);
    }

    public function test_a_member_adds_a_templates_items_to_the_end_of_the_checklist(): void
    {
        ChecklistItem::factory()->for($this->card)->completed()->create(['body' => 'Already here', 'position' => 5120]);

        $this->apply($this->template->id)->assertExactJson(['status' => 'Added Release (3 items) to the checklist.']);

        $items = $this->card->checklistItems()->get();
        $this->assertSame(['Already here', 'Tag', 'Deploy', 'Announce'], $items->pluck('body')->all());
        $this->assertSame([5120, 6144, 7168, 8192], $items->pluck('position')->all());
        $this->assertSame([false, false, false], $items->skip(1)->map->isCompleted()->values()->all());
        $this->assertSame([$this->client->id], $items->pluck('client_id')->unique()->values()->all());

        $activity = $this->card->activities()->sole();
        $this->assertSame(ActivityType::ChecklistTemplateApplied, $activity->type);
        $this->assertSame('added the checklist template Release (3 items)', $activity->description());
    }

    public function test_items_are_copied_so_later_template_changes_leave_the_card_alone(): void
    {
        $this->apply($this->template->id);

        $this->template->replaceItems(['Something else']);
        $this->template->delete();

        $this->assertSame(['Tag', 'Deploy', 'Announce'], $this->card->checklistItems()->pluck('body')->all());
    }

    public function test_without_javascript_it_redirects_back_to_the_checklist(): void
    {
        $this->apply($this->template->id, json: false)
            ->assertRedirect(route('client.boards.cards.show', [$this->client, $this->board, $this->card]).'#checklist')
            ->assertSessionHas('status', 'Added Release (3 items) to the checklist.');
    }

    public function test_another_clients_template_gets_404_and_a_malformed_id_is_refused(): void
    {
        $elsewhere = ChecklistTemplate::factory()->withItems(['Secret step'])->create();

        $this->apply($elsewhere->id)->assertNotFound();
        $this->apply('not-a-uuid')->assertUnprocessable()->assertJsonValidationErrors('checklist_template_id');

        $this->assertSame(0, $this->card->checklistItems()->count());
    }

    public function test_archived_cards_and_boards_and_outsiders_cannot_use_templates(): void
    {
        $this->card->forceFill(['archived_at' => now()])->save();
        $this->apply($this->template->id)->assertNotFound();

        $this->card->forceFill(['archived_at' => null])->save();
        $this->board->forceFill(['archived_at' => now()])->save();
        $this->apply($this->template->id)->assertForbidden();

        $this->assertSame(0, $this->card->checklistItems()->count());
    }

    public function test_the_checklist_tab_offers_the_clients_templates_by_name(): void
    {
        ChecklistTemplate::factory()->for($this->client)->withItems(['A'])->create(['name' => 'Onboarding']);
        ChecklistTemplate::factory()->withItems(['A'])->create(['name' => 'Another client']);

        $response = $this->actingAs($this->member)->get(route('client.cards.panel', [$this->client, $this->card]))->assertOk();
        $picker = HTMLDocument::createFromString('<!doctype html><body>'.$response->getContent(), LIBXML_NOERROR)
            ->querySelector('[data-panel-section="checklist"] form[data-template-picker]');

        $this->assertTrue($picker->hasAttribute('data-panel-ajax'));
        $options = array_map(fn ($option): string => trim($option->textContent), iterator_to_array($picker->querySelectorAll('option')));
        $this->assertSame(['Onboarding (1 item)', 'Release (3 items)'], $options);
    }

    public function test_there_is_no_picker_when_the_client_has_no_templates(): void
    {
        $this->template->delete();

        $this->actingAs($this->member)->get(route('client.cards.panel', [$this->client, $this->card]))
            ->assertOk()
            ->assertDontSee('Add from template');
    }
}
