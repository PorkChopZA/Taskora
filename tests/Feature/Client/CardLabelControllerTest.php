<?php

namespace Tests\Feature\Client;

use App\Enums\ActivityType;
use App\Enums\LabelColour;
use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use App\Models\Label;
use App\Models\Membership;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CardLabelControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Board $board;

    private Card $card;

    private User $member;

    private Label $urgent;

    private Label $bug;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->onPlan('team')->create();
        $this->board = Board::factory()->for($this->client)->create();
        $this->card = Card::factory()->for(Swimlane::factory()->for($this->board))->create(['title' => 'Write brief']);
        $this->member = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;
        $this->urgent = Label::factory()->for($this->board)->create(['name' => 'Urgent', 'colour' => LabelColour::Red]);
        $this->bug = Label::factory()->for($this->board)->create(['name' => 'Bug', 'colour' => LabelColour::Blue]);
    }

    /**
     * @param  list<string>  $ids
     */
    private function setLabels(array $ids): TestResponse
    {
        return $this->actingAs($this->member)->put(route('client.boards.cards.labels.update', [$this->client, $this->board, $this->card]), ['label_ids' => $ids]);
    }

    public function test_a_member_sets_a_cards_labels_and_each_change_is_recorded(): void
    {
        $this->setLabels([$this->urgent->id, $this->bug->id])
            ->assertRedirect(route('client.boards.cards.show', [$this->client, $this->board, $this->card]))
            ->assertSessionHas('status', 'Saved the labels.');
        $this->assertSame(['Bug', 'Urgent'], $this->card->labels()->pluck('name')->all());

        $this->setLabels([$this->bug->id]);
        $this->assertSame(['Bug'], $this->card->labels()->pluck('name')->all());

        $this->assertEqualsCanonicalizing(
            [['label_added', 'Urgent'], ['label_added', 'Bug'], ['label_removed', 'Urgent']],
            $this->card->activities()->get()->map(fn ($activity): array => [$activity->type->value, $activity->data['name']])->all(),
        );
    }

    public function test_sending_no_labels_clears_them(): void
    {
        $this->card->labels()->attach($this->urgent->id, ['client_id' => $this->client->id]);

        $this->actingAs($this->member)->put(route('client.boards.cards.labels.update', [$this->client, $this->board, $this->card]), []);

        $this->assertSame(0, $this->card->labels()->count());
        $this->assertSame(ActivityType::LabelRemoved, $this->card->activities()->sole()->type);
    }

    public function test_labels_from_another_board_are_refused(): void
    {
        $elsewhere = Label::factory()->for(Board::factory()->for($this->client))->create();
        $otherClient = Label::factory()->create();

        $this->setLabels([$this->urgent->id, $elsewhere->id])->assertSessionHasErrors(['label_ids' => 'Cards can only use labels from their own board.']);
        $this->setLabels([$otherClient->id])->assertSessionHasErrors('label_ids');

        $this->assertSame(0, $this->card->labels()->count());
    }

    public function test_the_board_shows_labels_on_cards_and_the_panel_offers_the_boards_labels(): void
    {
        $this->card->labels()->attach($this->urgent->id, ['client_id' => $this->client->id]);

        $this->actingAs($this->member)->get(route('client.boards.show', [$this->client, $this->board]))
            ->assertSee('bg-red-100 text-red-700">Urgent</span>', false);
        $this->actingAs($this->member)->get(route('client.boards.cards.show', [$this->client, $this->board, $this->card]))
            ->assertSee('name="label_ids[]" value="'.$this->urgent->id.'" class="size-3.5 accent-primary" checked', false)
            ->assertSee('value="'.$this->bug->id.'"', false);
    }

    public function test_archived_cards_and_boards_cannot_change_labels(): void
    {
        $archived = Card::factory()->for($this->card->swimlane)->archived()->create();
        $this->actingAs($this->member)->put(route('client.boards.cards.labels.update', [$this->client, $this->board, $archived]), ['label_ids' => [$this->urgent->id]])->assertNotFound();

        $this->board->forceFill(['archived_at' => now()])->save();
        $this->setLabels([$this->urgent->id])->assertForbidden();
    }
}
