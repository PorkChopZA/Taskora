<?php

namespace Tests\Feature;

use App\Enums\ActivityType;
use App\Models\Board;
use App\Models\Card;
use App\Models\CardActivity;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use LogicException;
use Tests\TestCase;

/**
 * Every card action writes exactly one history entry (ADR-12).
 */
class CardActivityTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Board $board;

    private Swimlane $todo;

    private Swimlane $done;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->client = Client::factory()->onPlan('team')->create();
        $this->board = Board::factory()->for($this->client)->create();
        $this->todo = Swimlane::factory()->for($this->board)->create(['name' => 'To do', 'position' => 1024]);
        $this->done = Swimlane::factory()->for($this->board)->create(['name' => 'Done', 'position' => 2048]);
        $this->member = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;
    }

    private function card(): Card
    {
        return Card::factory()->for($this->todo)->create(['title' => 'Write brief', 'description' => null, 'due_on' => null]);
    }

    /**
     * @param  array<string, mixed>|null  $data
     */
    private function assertOnlyActivity(Card $card, ActivityType $type, ?array $data = null): void
    {
        $activity = $card->activities()->sole();

        $this->assertSame($type, $activity->type);
        $this->assertSame($data, $activity->data);
        $this->assertSame($this->member->id, $activity->user_id);
        $this->assertSame($this->client->id, $activity->client_id);
        $this->assertSame($this->board->id, $activity->board_id);
    }

    public function test_adding_a_card_records_created(): void
    {
        $this->actingAs($this->member)->post(route('client.boards.swimlanes.cards.store', [$this->client, $this->board, $this->todo]), ['title' => 'New card']);

        $this->assertOnlyActivity(Card::sole(), ActivityType::Created, ['swimlane' => 'To do']);
    }

    public function test_moving_to_another_swimlane_records_moved_but_reordering_does_not(): void
    {
        $card = $this->card();
        Card::factory()->for($this->todo)->create(['position' => 99999]);

        $this->actingAs($this->member)->patch(route('client.boards.cards.move', [$this->client, $this->board, $card]), ['swimlane_id' => $this->todo->id, 'position' => 'bottom']);
        $this->assertSame(0, $card->activities()->count());

        $this->actingAs($this->member)->patchJson(route('client.boards.cards.move', [$this->client, $this->board, $card]), ['swimlane_id' => $this->done->id, 'position' => 'top']);
        $this->assertOnlyActivity($card, ActivityType::Moved, ['from' => 'To do', 'to' => 'Done']);
    }

    public function test_editing_records_one_entry_per_change(): void
    {
        $card = $this->card();

        $this->actingAs($this->member)->patch(route('client.boards.cards.update', [$this->client, $this->board, $card]), ['title' => 'Write the brief', 'description' => 'Two pages', 'due_on' => '2026-12-15']);

        $this->assertSame(
            [[ActivityType::Renamed, ['from' => 'Write brief', 'to' => 'Write the brief']], [ActivityType::DescriptionChanged, null], [ActivityType::DueDateSet, ['due_on' => '15 Dec 2026']]],
            $card->activities()->orderBy('created_at')->get()->map(fn (CardActivity $activity): array => [$activity->type, $activity->data])->all(),
        );
    }

    public function test_saving_without_changes_records_nothing_and_clearing_the_due_date_is_recorded(): void
    {
        $card = Card::factory()->for($this->todo)->create(['title' => 'Same', 'description' => 'Same', 'due_on' => '2026-12-15']);

        $this->actingAs($this->member)->patch(route('client.boards.cards.update', [$this->client, $this->board, $card]), ['title' => 'Same', 'description' => 'Same', 'due_on' => '2026-12-15']);
        $this->assertSame(0, $card->activities()->count());

        $this->actingAs($this->member)->patch(route('client.boards.cards.update', [$this->client, $this->board, $card]), ['title' => 'Same', 'description' => 'Same', 'due_on' => '']);
        $this->assertOnlyActivity($card, ActivityType::DueDateCleared, ['from' => '2026-12-15']);
    }

    public function test_assigning_and_unassigning_are_recorded(): void
    {
        $card = $this->card();
        $colleague = Membership::factory()->for($this->client)->onBoards($this->board)->for(User::factory()->state(['name' => 'Aisha Patel']))->create()->user;

        $this->actingAs($this->member)->post(route('client.boards.cards.assignees.store', [$this->client, $this->board, $card]), ['user_id' => $colleague->id]);
        $this->assertOnlyActivity($card, ActivityType::Assigned, ['name' => 'Aisha Patel']);

        $this->actingAs($this->member)->delete(route('client.boards.cards.assignees.destroy', [$this->client, $this->board, $card, $colleague]));
        $this->assertSame(ActivityType::Unassigned, $card->activities()->latest('created_at')->orderByDesc('id')->first()->type);
        $this->assertSame(2, $card->activities()->count());
    }

    public function test_archiving_and_restoring_are_recorded(): void
    {
        $card = $this->card();
        $this->board->admins()->attach($this->member, ['client_id' => $this->client->id]);

        $this->actingAs($this->member)->post(route('client.boards.cards.archive', [$this->client, $this->board, $card]));
        $this->assertOnlyActivity($card, ActivityType::Archived);

        $this->actingAs($this->member)->delete(route('client.boards.cards.restore', [$this->client, $this->board, $card]));
        $this->assertSame([ActivityType::Archived, ActivityType::Restored], $card->activities()->get()->pluck('type')->sortBy(fn ($type) => $type === ActivityType::Restored ? 1 : 0)->values()->all());
    }

    public function test_the_log_cannot_be_changed_or_deleted(): void
    {
        $activity = $this->card()->recordActivity(ActivityType::Archived, $this->member);

        try {
            $activity->forceFill(['type' => ActivityType::Restored])->save();
            $this->fail('An activity entry was updated.');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        $activity->delete();
    }

    public function test_the_card_panel_shows_the_history_in_words(): void
    {
        $card = $this->card();
        $card->recordActivity(ActivityType::Moved, $this->member, ['from' => 'To do', 'to' => 'Done']);

        $this->actingAs($this->member)->get(route('client.boards.cards.show', [$this->client, $this->board, $card]))
            ->assertSee('moved this card from To do to Done');
    }
}
