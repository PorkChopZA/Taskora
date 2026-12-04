<?php

namespace Tests\Feature;

use App\Enums\ActivityType;
use App\Enums\BillingPeriod;
use App\Enums\SubscriptionStatus;
use App\Mail\CardCommentedMail;
use App\Mail\CommentRequestAnsweredMail;
use App\Models\Board;
use App\Models\Card;
use App\Models\CardComment;
use App\Models\Client;
use App\Models\CommentRequest;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CommentRequestPageControllerTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = '0123456789abcdef0123456789abcdef01234567';

    private Client $client;

    private Board $board;

    private Card $card;

    private User $sender;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->client = Client::factory()->onPlan('team')->create(['name' => 'Acme']);
        $this->board = Board::factory()->for($this->client)->create();
        $this->card = Card::factory()->for(Swimlane::factory()->for($this->board))->create([
            'title' => 'Order steel beams',
            'description' => '<p>Twelve beams, 6 m each.</p>',
        ]);
        $this->sender = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;
        $this->sender->forceFill(['name' => 'Thandi'])->save();
    }

    private function request(array $attributes = []): CommentRequest
    {
        return CommentRequest::factory()->for($this->card)->withToken(self::TOKEN)->create($attributes + [
            'requested_by' => $this->sender->id,
            'recipient_email' => 'supplier@example.com',
            'reason' => 'Please confirm the delivery date.',
        ]);
    }

    private function url(): string
    {
        return route('comment-requests.show', self::TOKEN);
    }

    public function test_the_recipient_sees_the_reason_and_only_what_was_ticked(): void
    {
        $this->travel(-1)->hours();
        CardComment::factory()->for($this->card)->create(['user_id' => $this->sender->id, 'body' => 'Earlier team comment']);
        $this->travelBack();
        $this->request(['show_title' => true, 'show_description' => false, 'show_comments' => true]);
        $this->travel(1)->minutes();
        CardComment::factory()->for($this->card)->create(['user_id' => $this->sender->id, 'body' => 'Later team comment']);

        $this->get($this->url())
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSeeInOrder(['Thandi asks for your comment', 'Acme', 'Please confirm the delivery date.', 'Order steel beams', 'Earlier team comment'])
            ->assertDontSee('Twelve beams')
            ->assertDontSee('Later team comment')
            ->assertDontSee($this->board->name)
            ->assertSee('You can comment once.')
            ->assertSee('Send my one comment');
    }

    public function test_nothing_of_the_card_shows_when_nothing_was_ticked(): void
    {
        $this->request(['show_title' => false, 'show_description' => false, 'show_comments' => false]);

        $this->get($this->url())
            ->assertOk()
            ->assertSee('Please confirm the delivery date.')
            ->assertDontSee('Order steel beams')
            ->assertSee("Thandi didn't share the card's details.", false);
    }

    public function test_the_description_shows_when_ticked_and_other_outside_people_stay_anonymous(): void
    {
        $other = CommentRequest::factory()->for($this->card)->create(['recipient_email' => 'other@example.com', 'commented_at' => now()]);
        $this->travel(-1)->hours();
        CardComment::factory()->for($this->card)->create(['user_id' => null, 'comment_request_id' => $other->id, 'body' => 'Answer from elsewhere']);
        $this->travelBack();
        $this->request(['show_description' => true, 'show_comments' => true]);

        $this->get($this->url())
            ->assertOk()
            ->assertSee('Twelve beams, 6 m each.')
            ->assertSeeInOrder(['Someone outside the team', 'Answer from elsewhere'])
            ->assertDontSee('other@example.com');
    }

    public function test_the_recipient_comments_once_and_the_sender_is_emailed(): void
    {
        $commentRequest = $this->request();

        $this->post(route('comment-requests.store', self::TOKEN), ['body' => " Delivery is on Friday. \n"])
            ->assertRedirect($this->url())
            ->assertSessionHas('status', 'Thank you. Your comment was sent, and this card is now read-only for you.');

        $comment = CardComment::sole();
        $this->assertSame('Delivery is on Friday.', $comment->body);
        $this->assertNull($comment->user_id);
        $this->assertSame($commentRequest->id, $comment->comment_request_id);
        $this->assertSame('supplier@example.com', $comment->authorName());
        $this->assertNotNull($commentRequest->fresh()->commented_at);
        $this->assertSame(ActivityType::Commented, $this->card->activities()->sole()->type);

        Mail::assertQueued(CommentRequestAnsweredMail::class, function (CommentRequestAnsweredMail $mail): bool {
            $mail->assertHasSubject('supplier@example.com responded to your comment request on "Order steel beams"');
            $mail->assertSeeInOrderInText([
                'Please confirm the delivery date.',
                'Delivery is on Friday.',
                route('client.boards.cards.show', [$this->client, $this->board, $this->card]).'#comments',
            ]);

            return $mail->hasTo($this->sender->email);
        });
        Mail::assertQueuedCount(1);

        $this->get($this->url())
            ->assertOk()
            ->assertSee('You have commented, so this card is now read-only for you.')
            ->assertSee('Delivery is on Friday.')
            ->assertDontSee('Send my one comment');
    }

    public function test_a_sender_who_follows_the_card_gets_only_the_response_email_and_followers_get_theirs(): void
    {
        $this->request();
        $follower = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;
        $this->card->addFollower($this->sender);
        $this->card->addFollower($follower);

        $this->post(route('comment-requests.store', self::TOKEN), ['body' => 'Delivery is on Friday.']);

        Mail::assertQueued(CommentRequestAnsweredMail::class, fn (CommentRequestAnsweredMail $mail): bool => $mail->hasTo($this->sender->email));
        Mail::assertQueued(CardCommentedMail::class, fn (CardCommentedMail $mail): bool => $mail->hasTo($follower->email)
            && $mail->envelope()->subject === 'supplier@example.com commented on "Order steel beams"');
        Mail::assertNotQueued(CardCommentedMail::class, fn (CardCommentedMail $mail): bool => $mail->hasTo($this->sender->email));
    }

    public function test_a_sender_who_lost_access_to_the_board_is_not_emailed(): void
    {
        $this->request();
        $this->board->members()->detach($this->sender->id);

        $this->post(route('comment-requests.store', self::TOKEN), ['body' => 'Delivery is on Friday.']);

        $this->assertSame(1, CardComment::count());
        Mail::assertNotQueued(CommentRequestAnsweredMail::class);
    }

    public function test_a_link_sent_before_a_downgrade_still_takes_its_comment(): void
    {
        $this->request();
        Subscription::query()->where('client_id', $this->client->id)->delete();

        $this->get($this->url())->assertOk();
        $this->post(route('comment-requests.store', self::TOKEN), ['body' => 'Still fine.'])->assertRedirect($this->url());

        $this->assertSame(['Still fine.'], CardComment::query()->pluck('body')->all());
    }

    public function test_the_response_shows_in_the_card_logs_under_the_recipients_email(): void
    {
        $this->request();
        $teamComment = CardComment::factory()->for($this->card)->create(['user_id' => $this->sender->id, 'body' => 'Team note']);
        $this->card->recordActivity(ActivityType::Commented, $this->sender, ['comment_id' => $teamComment->id]);

        $this->post(route('comment-requests.store', self::TOKEN), ['body' => 'Delivery is on Friday.']);

        $html = $this->actingAs($this->sender)->get(route('client.cards.panel', [$this->client, $this->card]))->assertOk()->getContent();
        $logs = substr($html, strpos($html, 'id="logs"'));

        $this->assertStringContainsString('supplier@example.com', $logs);
        $this->assertStringContainsString('commented through an outside comment request', $logs);
        $this->assertSame(1, substr_count($logs, 'commented'), 'Members\' comments stay out of the Logs.');
    }

    public function test_a_second_comment_is_refused(): void
    {
        $this->request();

        $this->post(route('comment-requests.store', self::TOKEN), ['body' => 'First']);
        $this->post(route('comment-requests.store', self::TOKEN), ['body' => 'Second'])
            ->assertSessionHas('status', 'You have already commented on this card, so it is read-only for you.');

        $this->assertSame(['First'], CardComment::query()->pluck('body')->all());
    }

    public function test_an_empty_comment_is_refused(): void
    {
        $this->request();

        $this->post(route('comment-requests.store', self::TOKEN), ['body' => '   '])->assertSessionHasErrors('body');

        $this->assertSame(0, CardComment::count());
    }

    public function test_an_unknown_expired_or_revoked_link_is_unavailable(): void
    {
        $this->get(route('comment-requests.show', str_repeat('a', 40)))->assertNotFound()->assertSee('This link is no longer available');

        $commentRequest = $this->request(['expires_at' => now()->subMinute()]);
        $this->get($this->url())->assertNotFound()->assertDontSee('Order steel beams');
        $this->post(route('comment-requests.store', self::TOKEN), ['body' => 'Late'])->assertNotFound();

        $commentRequest->forceFill(['expires_at' => now()->addDay(), 'revoked_at' => now()])->save();
        $this->get($this->url())->assertNotFound();

        $this->assertSame(0, CardComment::count());
    }

    public function test_the_link_closes_when_the_card_or_board_is_archived_or_the_client_is_suspended(): void
    {
        $this->request();
        $this->get($this->url())->assertOk();

        $this->card->forceFill(['archived_at' => now()])->save();
        $this->get($this->url())->assertNotFound();
        $this->card->forceFill(['archived_at' => null])->save();

        $this->board->forceFill(['archived_at' => now()])->save();
        $this->get($this->url())->assertNotFound();
        $this->board->forceFill(['archived_at' => null])->save();

        $this->client->forceFill(['suspended_at' => now()])->save();
        $this->get($this->url())->assertNotFound();
    }

    public function test_the_link_closes_while_the_client_is_read_only(): void
    {
        $this->request();
        Subscription::query()->where('client_id', $this->client->id)->delete();
        (new Subscription)->forceFill([
            'client_id' => $this->client->id,
            'plan_id' => Plan::query()->where('code', 'team')->value('id'),
            'billing_period' => BillingPeriod::Monthly,
            'members' => 5,
            'amount_cents' => 0,
            'status' => SubscriptionStatus::ReadOnly,
            'provider' => Subscription::PROVIDER_MANUAL,
        ])->save();

        $this->get($this->url())->assertNotFound();
    }
}
