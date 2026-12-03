<?php

namespace Tests\Feature;

use App\Enums\ActivityType;
use App\Jobs\SendCardFollowerDigest;
use App\Mail\CardChangesDigestMail;
use App\Mail\CardCommentedMail;
use App\Mail\CardMovedMail;
use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * What a card's followers are emailed, and when (ADR-26): moves and comments at once, other changes in one
 * digest per 15-minute window, and never about their own actions.
 */
class CardFollowerNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Board $board;

    private Swimlane $todo;

    private Swimlane $doing;

    private Card $card;

    private User $lerato;

    private User $aisha;

    private User $sipho;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->client = Client::factory()->onPlan('team')->create();
        $this->board = Board::factory()->for($this->client)->create();
        $this->todo = Swimlane::factory()->for($this->board)->create(['name' => 'To do', 'position' => 1024]);
        $this->doing = Swimlane::factory()->for($this->board)->create(['name' => 'Doing', 'position' => 2048]);
        $this->card = Card::factory()->for($this->todo)->create(['title' => 'Write brief']);
        $this->lerato = Membership::factory()->for($this->client)->onBoards($this->board)->for(User::factory()->state(['name' => 'Lerato Dlamini']))->create()->user;
        $this->aisha = Membership::factory()->for($this->client)->onBoards($this->board)->for(User::factory()->state(['name' => 'Aisha Patel', 'timezone' => 'Africa/Johannesburg']))->create()->user;
        $this->sipho = Membership::factory()->for($this->client)->onBoards($this->board)->for(User::factory()->state(['name' => 'Sipho Nkosi']))->create()->user;
        $this->card->addFollower($this->lerato);
        $this->card->addFollower($this->aisha);
    }

    public function test_moving_a_card_to_another_swimlane_emails_the_other_followers(): void
    {
        $this->actingAs($this->lerato)
            ->patch(route('client.boards.cards.move', [$this->client, $this->board, $this->card]), ['swimlane_id' => $this->doing->id, 'position' => 'bottom'])
            ->assertRedirect();

        Mail::assertQueuedCount(1);
        Mail::assertQueued(CardMovedMail::class, fn (CardMovedMail $mail): bool => $mail->hasTo($this->aisha->email)
            && $mail->card->is($this->card)
            && $mail->movedBy->is($this->lerato)
            && $mail->fromSwimlane === 'To do'
            && $mail->toSwimlane === 'Doing');
    }

    public function test_reordering_within_a_swimlane_sends_nothing(): void
    {
        $this->actingAs($this->sipho)
            ->patch(route('client.boards.cards.move', [$this->client, $this->board, $this->card]), ['swimlane_id' => $this->todo->id, 'position' => 'top'])
            ->assertRedirect();

        Mail::assertNothingQueued();
    }

    public function test_a_comment_emails_the_followers_except_its_author(): void
    {
        $this->actingAs($this->aisha)
            ->post(route('client.boards.cards.comments.store', [$this->client, $this->board, $this->card]), ['body' => 'Draft is ready for review.'])
            ->assertRedirect();

        Mail::assertQueuedCount(1);
        Mail::assertQueued(CardCommentedMail::class, fn (CardCommentedMail $mail): bool => $mail->hasTo($this->lerato->email)
            && $mail->author->is($this->aisha)
            && $mail->commentBody === 'Draft is ready for review.');
    }

    public function test_a_non_follower_comment_emails_every_follower_once(): void
    {
        $this->actingAs($this->sipho)
            ->post(route('client.boards.cards.comments.store', [$this->client, $this->board, $this->card]), ['body' => 'Looks good.']);

        Mail::assertQueuedCount(2);
        Mail::assertQueued(CardCommentedMail::class, fn (CardCommentedMail $mail): bool => $mail->hasTo($this->lerato->email) && count($mail->to) === 1);
        Mail::assertQueued(CardCommentedMail::class, fn (CardCommentedMail $mail): bool => $mail->hasTo($this->aisha->email) && count($mail->to) === 1);
    }

    public function test_other_changes_open_one_window_and_queue_one_delayed_digest(): void
    {
        Queue::fake();
        $this->freezeSecond();

        $this->actingAs($this->sipho)
            ->patch(route('client.boards.cards.update', [$this->client, $this->board, $this->card]), ['title' => 'Write the brief', 'due_on' => '2026-12-15'])
            ->assertRedirect();
        $this->actingAs($this->sipho)
            ->put(route('client.boards.cards.priority.update', [$this->client, $this->board, $this->card]), ['priority' => 'high']);

        Queue::assertPushed(SendCardFollowerDigest::class, 1);
        Queue::assertPushed(SendCardFollowerDigest::class, fn (SendCardFollowerDigest $job): bool => $job->card->is($this->card)
            && $job->delay->equalTo(now()->addMinutes(15)));
        $this->assertTrue($this->card->fresh()->follower_digest_since->equalTo(now()));
        Mail::assertNothingQueued();
    }

    public function test_the_digest_lists_the_windows_changes_and_leaves_out_each_followers_own(): void
    {
        Queue::fake();
        $this->travelTo('2026-11-30 08:00:00');
        $this->card->recordActivity(ActivityType::Renamed, $this->lerato, ['from' => 'Brief', 'to' => 'Write brief']);
        $this->travelTo('2026-11-30 08:05:00');
        $this->card->recordActivity(ActivityType::LabelAdded, $this->sipho, ['name' => 'Urgent']);
        $this->card->recordActivity(ActivityType::Moved, $this->sipho, ['from' => 'To do', 'to' => 'Doing']);
        Mail::fake();

        $this->travelTo('2026-11-30 08:15:00');
        (new SendCardFollowerDigest($this->card))->handle();

        Mail::assertQueuedCount(2);
        Mail::assertQueued(CardChangesDigestMail::class, fn (CardChangesDigestMail $mail): bool => $mail->hasTo($this->aisha->email)
            && $mail->changes === [
                ['who' => 'Lerato Dlamini', 'what' => 'renamed this card from "Brief"', 'at' => '30 Nov 2026, 10:00'],
                ['who' => 'Sipho Nkosi', 'what' => 'added the label Urgent', 'at' => '30 Nov 2026, 10:05'],
            ]);
        Mail::assertQueued(CardChangesDigestMail::class, fn (CardChangesDigestMail $mail): bool => $mail->hasTo($this->lerato->email)
            && array_column($mail->changes, 'what') === ['added the label Urgent']);
        $this->assertNull($this->card->fresh()->follower_digest_since);
    }

    public function test_a_follower_whose_own_changes_are_all_there_is_gets_no_digest(): void
    {
        Queue::fake();
        $this->card->recordActivity(ActivityType::DescriptionChanged, $this->lerato);
        Mail::fake();

        (new SendCardFollowerDigest($this->card))->handle();

        Mail::assertQueuedCount(1);
        Mail::assertQueued(CardChangesDigestMail::class, fn (CardChangesDigestMail $mail): bool => $mail->hasTo($this->aisha->email));
    }

    public function test_a_change_after_the_digest_opens_a_new_window(): void
    {
        Queue::fake();
        $this->card->recordActivity(ActivityType::DescriptionChanged, $this->sipho);
        (new SendCardFollowerDigest($this->card))->handle();
        Mail::fake();

        $this->travel(1)->minutes();
        $this->card->recordActivity(ActivityType::PriorityChanged, $this->sipho, ['from' => 'Medium', 'to' => 'High']);
        Queue::assertPushed(SendCardFollowerDigest::class, 2);

        $this->travel(15)->minutes();
        (new SendCardFollowerDigest($this->card))->handle();

        Mail::assertQueued(CardChangesDigestMail::class, fn (CardChangesDigestMail $mail): bool => array_column($mail->changes, 'what') === ['changed the priority from Medium to High']);
    }

    public function test_a_digest_job_for_a_closed_window_sends_nothing(): void
    {
        (new SendCardFollowerDigest($this->card))->handle();

        Mail::assertNothingQueued();
    }

    public function test_adding_a_card_sends_nothing_and_opens_no_window(): void
    {
        Queue::fake();

        $this->actingAs($this->sipho)
            ->post(route('client.boards.swimlanes.cards.store', [$this->client, $this->board, $this->todo]), ['title' => 'New card']);

        Queue::assertNothingPushed();
        Mail::assertNothingQueued();
    }

    public function test_the_digest_job_is_dropped_if_the_card_is_deleted(): void
    {
        $this->assertTrue((new SendCardFollowerDigest($this->card))->deleteWhenMissingModels);
    }

    public function test_a_follower_who_can_no_longer_see_the_board_gets_no_email(): void
    {
        $this->board->members()->detach($this->aisha->id);

        $this->actingAs($this->sipho)
            ->patch(route('client.boards.cards.move', [$this->client, $this->board, $this->card]), ['swimlane_id' => $this->doing->id, 'position' => 'bottom'])
            ->assertRedirect();

        Mail::assertQueuedCount(1);
        Mail::assertQueued(CardMovedMail::class, fn (CardMovedMail $mail): bool => $mail->hasTo($this->lerato->email));
    }

    public function test_a_follower_who_can_no_longer_see_the_board_gets_no_digest(): void
    {
        Queue::fake();
        $this->card->recordActivity(ActivityType::DescriptionChanged, $this->sipho);
        $this->board->members()->detach($this->aisha->id);
        Mail::fake();

        (new SendCardFollowerDigest($this->card->fresh()))->handle();

        Mail::assertQueuedCount(1);
        Mail::assertQueued(CardChangesDigestMail::class, fn (CardChangesDigestMail $mail): bool => $mail->hasTo($this->lerato->email));
    }
}
