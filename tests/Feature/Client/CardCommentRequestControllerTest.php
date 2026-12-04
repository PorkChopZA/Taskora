<?php

namespace Tests\Feature\Client;

use App\Enums\ActivityType;
use App\Mail\CommentRequestMail;
use App\Models\Board;
use App\Models\Card;
use App\Models\CardComment;
use App\Models\Client;
use App\Models\CommentRequest;
use App\Models\Membership;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CardCommentRequestControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Board $board;

    private Card $card;

    private User $member;

    private User $colleague;

    private User $administrator;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->client = Client::factory()->onPlan('team')->create(['name' => 'Acme']);
        $this->board = Board::factory()->for($this->client)->create();
        $this->card = Card::factory()->for(Swimlane::factory()->for($this->board))->create();
        $this->member = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;
        $this->colleague = Membership::factory()->for($this->client)->onBoards($this->board)->create()->user;
        $this->administrator = Membership::factory()->admin()->for($this->client)->onBoards($this->board)->create()->user;
    }

    private function storeUrl(?Card $card = null): string
    {
        return route('client.boards.cards.comment-requests.store', [$this->client, $this->board, $card ?? $this->card]);
    }

    private function revokeUrl(CommentRequest $commentRequest): string
    {
        return route('client.boards.cards.comment-requests.destroy', [$this->client, $this->board, $this->card, $commentRequest]);
    }

    /**
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return $overrides + [
            'recipient_email' => ' Supplier@Example.com ',
            'reason' => 'Please confirm the delivery date.',
            'show_title' => '1',
            'show_comments' => '1',
        ];
    }

    public function test_a_member_asks_someone_outside_and_the_email_carries_a_working_link(): void
    {
        $response = $this->actingAs($this->member)->post($this->storeUrl(), $this->form());

        $response->assertRedirect(route('client.boards.cards.show', [$this->client, $this->board, $this->card]).'#comments');
        $response->assertSessionHas('status', 'Asked supplier@example.com for a comment.');

        $commentRequest = CommentRequest::sole();
        $this->assertSame('supplier@example.com', $commentRequest->recipient_email);
        $this->assertSame('Please confirm the delivery date.', $commentRequest->reason);
        $this->assertTrue($commentRequest->show_title);
        $this->assertFalse($commentRequest->show_description);
        $this->assertTrue($commentRequest->show_comments);
        $this->assertSame($this->member->id, $commentRequest->requested_by);
        $this->assertSame($this->client->id, $commentRequest->client_id);
        $this->assertTrue($commentRequest->expires_at->between(now()->addDays(30)->subMinute(), now()->addDays(30)->addMinute()));

        Mail::assertSent(CommentRequestMail::class, function (CommentRequestMail $mail) use ($commentRequest): bool {
            return $mail->hasTo('supplier@example.com')
                && strlen($mail->token) === 40
                && CommentRequest::hashToken($mail->token) === $commentRequest->token_hash;
        });

        $activity = $this->card->activities()->sole();
        $this->assertSame(ActivityType::CommentRequested, $activity->type);
        $this->assertSame('asked supplier@example.com for a comment', $activity->description());
    }

    public function test_the_email_puts_the_reason_first_then_the_link_then_the_one_comment_rule(): void
    {
        $this->member->forceFill(['name' => 'Thandi'])->save();
        $this->actingAs($this->member)->post($this->storeUrl(), $this->form());

        Mail::assertSent(CommentRequestMail::class, function (CommentRequestMail $mail): bool {
            $mail->assertHasSubject('Thandi asks for your comment');
            $mail->assertSeeInOrderInText([
                'Please confirm the delivery date.',
                route('comment-requests.show', $mail->token),
                'You can add one comment.',
                'After you send it, the card is read-only for you.',
            ]);
            $mail->assertDontSeeInText($this->member->email);

            return true;
        });
    }

    public function test_the_email_address_and_reason_are_required(): void
    {
        $this->actingAs($this->member)
            ->post($this->storeUrl(), $this->form(['recipient_email' => 'not an email', 'reason' => '  ']))
            ->assertSessionHasErrorsIn('commentRequest', ['recipient_email', 'reason']);

        $this->assertSame(0, CommentRequest::count());
        Mail::assertNothingSent();
    }

    public function test_archived_cards_and_people_without_the_board_cannot_ask(): void
    {
        $archived = Card::factory()->archived()->for(Swimlane::factory()->for($this->board))->create();
        $outsider = Membership::factory()->for($this->client)->create()->user;

        $this->actingAs($this->member)->post($this->storeUrl($archived), $this->form())->assertNotFound();
        $this->actingAs($outsider)->post($this->storeUrl(), $this->form())->assertForbidden();

        $this->assertSame(0, CommentRequest::count());
        Mail::assertNothingSent();
    }

    public function test_the_sender_revokes_a_waiting_request_and_it_is_logged(): void
    {
        $commentRequest = CommentRequest::factory()->for($this->card)->create(['requested_by' => $this->member->id, 'recipient_email' => 'a@example.com']);

        $this->actingAs($this->member)->delete($this->revokeUrl($commentRequest))
            ->assertSessionHas('status', 'Revoked the comment request to a@example.com.');

        $this->assertTrue($commentRequest->fresh()->isRevoked());
        $this->assertSame('revoked the comment request to a@example.com', $this->card->activities()->sole()->description());
    }

    public function test_only_the_sender_and_board_administrators_revoke_and_only_while_waiting(): void
    {
        $commentRequest = CommentRequest::factory()->for($this->card)->create(['requested_by' => $this->member->id]);
        $answered = CommentRequest::factory()->for($this->card)->create(['requested_by' => $this->member->id, 'commented_at' => now()]);

        $this->actingAs($this->colleague)->delete($this->revokeUrl($commentRequest))->assertForbidden();
        $this->actingAs($this->member)->delete($this->revokeUrl($answered))->assertForbidden();
        $this->assertFalse($commentRequest->fresh()->isRevoked());

        $this->actingAs($this->administrator)->delete($this->revokeUrl($commentRequest))->assertRedirect();
        $this->assertTrue($commentRequest->fresh()->isRevoked());
    }

    public function test_plans_without_outside_comments_refuse_new_requests_and_say_why(): void
    {
        $client = Client::factory()->create(['name' => 'Solo']);
        $board = Board::factory()->for($client)->create();
        $card = Card::factory()->for(Swimlane::factory()->for($board))->create();
        $owner = Membership::factory()->admin()->for($client)->create()->user;
        $sent = CommentRequest::factory()->for($card)->create(['requested_by' => $owner->id, 'recipient_email' => 'sent-before@example.com']);

        $this->actingAs($owner)
            ->post(route('client.boards.cards.comment-requests.store', [$client, $board, $card]), $this->form())
            ->assertSessionHasErrorsIn('commentRequest', ['recipient_email' => "Outside comments aren't included in Solo's plan. A client administrator can change the plan."]);
        $this->assertSame(1, CommentRequest::count());
        Mail::assertNothingSent();

        $this->actingAs($owner)
            ->get(route('client.cards.panel', [$client, $card]))
            ->assertSee("Asking people outside your team for a comment isn't included in your plan.", false)
            ->assertSee(route('client.plan.show', $client), false)
            ->assertDontSee('Request a comment from someone outside')
            ->assertSee('sent-before@example.com');

        $this->actingAs($owner)
            ->delete(route('client.boards.cards.comment-requests.destroy', [$client, $board, $card, $sent]))
            ->assertRedirect();
        $this->assertTrue($sent->fresh()->isRevoked());
    }

    public function test_the_card_lists_requests_and_shows_an_outside_comment_by_email(): void
    {
        $waiting = CommentRequest::factory()->for($this->card)->create(['requested_by' => $this->member->id, 'recipient_email' => 'waiting@example.com']);
        $answered = CommentRequest::factory()->for($this->card)->create(['requested_by' => $this->member->id, 'recipient_email' => 'answered@example.com', 'commented_at' => now()]);
        CardComment::factory()->for($this->card)->create(['user_id' => null, 'comment_request_id' => $answered->id, 'body' => 'Delivery is on Friday.']);

        $this->actingAs($this->member)
            ->get(route('client.cards.panel', [$this->client, $this->card]))
            ->assertOk()
            ->assertSee('Request a comment from someone outside')
            ->assertSeeInOrder(['answered@example.com', 'Commented'])
            ->assertSeeInOrder(['waiting@example.com', 'Waiting', 'Revoke'])
            ->assertSeeInOrder(['answered@example.com', 'Outside', 'Delivery is on Friday.'])
            ->assertSee($this->revokeUrl($waiting), false)
            ->assertDontSee($this->revokeUrl($answered), false);
    }
}
