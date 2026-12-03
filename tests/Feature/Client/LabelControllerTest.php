<?php

namespace Tests\Feature\Client;

use App\Enums\LabelColour;
use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use App\Models\Label;
use App\Models\Membership;
use App\Models\Swimlane;
use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LabelControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Board $board;

    private User $boardAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->onPlan('team')->create();
        $this->board = Board::factory()->for($this->client)->create();
        $this->boardAdmin = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;
        $this->board->admins()->attach($this->boardAdmin, ['client_id' => $this->client->id]);
    }

    public function test_a_board_administrator_adds_a_label_to_the_board(): void
    {
        $this->actingAs($this->boardAdmin)
            ->post(route('client.boards.labels.store', [$this->client, $this->board]), ['name' => '  Urgent  ', 'colour' => 'red'])
            ->assertRedirect(route('client.boards.edit', [$this->client, $this->board]).'#labels')
            ->assertSessionHas('status', 'Added the label Urgent.');

        $label = Label::sole();
        $this->assertSame('Urgent', $label->name);
        $this->assertSame(LabelColour::Red, $label->colour);
        $this->assertSame($this->client->id, $label->client_id);
    }

    public function test_a_label_needs_a_name_and_one_of_the_eight_colours(): void
    {
        $this->actingAs($this->boardAdmin)->post(route('client.boards.labels.store', [$this->client, $this->board]), ['name' => '', 'colour' => 'pink'])
            ->assertSessionHasErrorsIn('label', ['name', 'colour']);
        $this->actingAs($this->boardAdmin)->post(route('client.boards.labels.store', [$this->client, $this->board]), ['name' => str_repeat('a', 41), 'colour' => 'red'])
            ->assertSessionHasErrorsIn('label', 'name');

        $this->assertSame(0, Label::count());
    }

    public function test_label_names_are_unique_on_a_board_regardless_of_capitals_but_may_repeat_on_other_boards(): void
    {
        Label::factory()->for($this->board)->create(['name' => 'Urgent']);
        Label::factory()->for(Board::factory()->for($this->client))->create(['name' => 'Bug']);

        $this->actingAs($this->boardAdmin)->post(route('client.boards.labels.store', [$this->client, $this->board]), ['name' => 'URGENT', 'colour' => 'red'])
            ->assertSessionHasErrorsIn('label', ['name' => 'This board already has a label with that name.']);
        $this->actingAs($this->boardAdmin)->post(route('client.boards.labels.store', [$this->client, $this->board]), ['name' => 'Bug', 'colour' => 'blue'])
            ->assertSessionHasNoErrors();

        $this->assertSame(['Bug', 'Urgent'], $this->board->labels()->pluck('name')->all());
    }

    public function test_a_rejected_label_name_does_not_leak_into_the_board_name_field(): void
    {
        $this->board->update(['name' => 'Website']);
        Label::factory()->for($this->board)->create(['name' => 'Urgent']);

        $response = $this->actingAs($this->boardAdmin)
            ->from(route('client.boards.edit', [$this->client, $this->board]))
            ->followingRedirects()
            ->post(route('client.boards.labels.store', [$this->client, $this->board]), ['name' => 'urgent', 'colour' => 'red'])
            ->assertSee('This board already has a label with that name.');

        $page = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
        $this->assertSame('Website', $page->getElementById('name')->getAttribute('value'));
        $this->assertSame('urgent', $page->getElementById('new-label-name')->getAttribute('value'));
    }

    public function test_a_board_administrator_renames_and_recolours_a_label(): void
    {
        $label = Label::factory()->for($this->board)->create(['name' => 'Urgent', 'colour' => LabelColour::Red]);

        $this->actingAs($this->boardAdmin)->patch(route('client.boards.labels.update', [$this->client, $this->board, $label]), ['name' => 'Urgent', 'colour' => 'orange'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->boardAdmin)->patch(route('client.boards.labels.update', [$this->client, $this->board, $label]), ['name' => 'Blocker', 'colour' => 'orange']);

        $label->refresh();
        $this->assertSame('Blocker', $label->name);
        $this->assertSame(LabelColour::Orange, $label->colour);
    }

    public function test_deleting_a_label_takes_it_off_every_card(): void
    {
        $label = Label::factory()->for($this->board)->create(['name' => 'Urgent']);
        $card = Card::factory()->for(Swimlane::factory()->for($this->board))->create();
        $card->labels()->attach($label->id, ['client_id' => $this->client->id]);

        $this->actingAs($this->boardAdmin)->delete(route('client.boards.labels.destroy', [$this->client, $this->board, $label]))
            ->assertSessionHas('status', 'Deleted the label Urgent.');

        $this->assertModelMissing($label);
        $this->assertSame(0, $card->labels()->count());
    }

    public function test_the_settings_page_lists_the_boards_labels(): void
    {
        Label::factory()->for($this->board)->create(['name' => 'Urgent']);
        Label::factory()->for(Board::factory()->for($this->client))->create(['name' => 'Other board label']);

        $this->actingAs($this->boardAdmin)->get(route('client.boards.edit', [$this->client, $this->board]))
            ->assertSee('value="Urgent"', false)
            ->assertDontSee('Other board label');
    }

    public function test_a_label_from_another_board_gets_404_and_archived_boards_are_read_only(): void
    {
        $elsewhere = Label::factory()->for(Board::factory()->for($this->client))->create(['name' => 'Other']);

        $this->actingAs($this->boardAdmin)->patch(route('client.boards.labels.update', [$this->client, $this->board, $elsewhere]), ['name' => 'Hacked', 'colour' => 'red'])->assertNotFound();
        $this->actingAs($this->boardAdmin)->delete(route('client.boards.labels.destroy', [$this->client, $this->board, $elsewhere]))->assertNotFound();

        $this->board->forceFill(['archived_at' => now()])->save();
        $this->actingAs($this->boardAdmin)->post(route('client.boards.labels.store', [$this->client, $this->board]), ['name' => 'New', 'colour' => 'red'])->assertForbidden();

        $this->assertSame('Other', $elsewhere->fresh()->name);
    }
}
