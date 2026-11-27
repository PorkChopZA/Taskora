<?php

namespace Tests\Feature\Client;

use App\Enums\ActivityType;
use App\Models\Board;
use App\Models\Card;
use App\Models\CardComment;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CardCommentControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Board $board;

    private Card $card;

    private User $author;

    private User $colleague;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->create();
        $this->board = Board::factory()->for($this->client)->create();
        $this->card = Card::factory()->for(Swimlane::factory()->for($this->board))->create();
        $this->author = Membership::factory()->for($this->client)->for(User::factory()->state(['name' => 'Lerato Dlamini']))->create()->user;
        $this->colleague = Membership::factory()->for($this->client)->create()->user;
    }

    private function comment(?User $by = null, string $body = 'First thoughts'): CardComment
    {
        return CardComment::factory()->for($this->card)->create(['user_id' => ($by ?? $this->author)->id, 'body' => $body]);
    }

    public function test_a_member_adds_a_comment_and_it_is_recorded(): void
    {
        $this->actingAs($this->author)
            ->post(route('client.boards.cards.comments.store', [$this->client, $this->board, $this->card]), ['body' => "  Line one\nLine two  "])
            ->assertRedirect(route('client.boards.cards.show', [$this->client, $this->board, $this->card]).'#activity')
            ->assertSessionHas('status', 'Comment added.');

        $comment = CardComment::sole();
        $this->assertSame("Line one\nLine two", $comment->body);
        $this->assertTrue($comment->author->is($this->author));
        $this->assertSame($this->client->id, $comment->client_id);
        $this->assertSame(['comment_id' => $comment->id], $this->card->activities()->sole()->data);
        $this->assertSame(ActivityType::Commented, $this->card->activities()->sole()->type);
    }

    public function test_a_comment_needs_text_of_at_most_5000_characters(): void
    {
        $this->actingAs($this->author)->post(route('client.boards.cards.comments.store', [$this->client, $this->board, $this->card]), ['body' => '   '])
            ->assertSessionHasErrors(['body' => 'The body field is required.']);
        $this->actingAs($this->author)->post(route('client.boards.cards.comments.store', [$this->client, $this->board, $this->card]), ['body' => str_repeat('a', 5001)])
            ->assertSessionHasErrors('body');

        $this->assertSame(0, CardComment::count());
    }

    public function test_comments_are_shown_as_plain_text(): void
    {
        $this->comment(body: '<script>alert("x")</script> **not bold**');

        $this->actingAs($this->colleague)->get(route('client.boards.cards.show', [$this->client, $this->board, $this->card]))
            ->assertSee('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt; **not bold**', false)
            ->assertDontSee('<script>alert', false);
    }

    public function test_the_timeline_shows_comments_and_activity_newest_first(): void
    {
        $this->travel(-2)->hours();
        $this->card->recordActivity(ActivityType::Created, $this->author, ['swimlane' => 'To do']);
        $this->travel(1)->hours();
        $this->comment(body: 'Middle comment');
        $this->travelBack();
        $this->card->recordActivity(ActivityType::Moved, $this->author, ['from' => 'To do', 'to' => 'Done']);

        $this->actingAs($this->colleague)->get(route('client.boards.cards.show', [$this->client, $this->board, $this->card]))
            ->assertSeeInOrder(['moved this card from To do to Done', 'Middle comment', 'added this card to To do']);
    }

    public function test_the_author_edits_their_comment_and_it_is_marked_edited(): void
    {
        $comment = $this->comment();

        $this->actingAs($this->author)
            ->patch(route('client.boards.cards.comments.update', [$this->client, $this->board, $this->card, $comment]), ['body' => 'Second thoughts'])
            ->assertSessionHas('status', 'Comment updated.');

        $comment->refresh();
        $this->assertSame('Second thoughts', $comment->body);
        $this->assertNotNull($comment->edited_at);
        $this->actingAs($this->author)->get(route('client.boards.cards.show', [$this->client, $this->board, $this->card]))->assertSee('· edited');
    }

    public function test_nobody_else_edits_a_comment_not_even_an_administrator(): void
    {
        $comment = $this->comment();
        $admin = Membership::factory()->admin()->for($this->client)->create()->user;

        $this->actingAs($this->colleague)->patch(route('client.boards.cards.comments.update', [$this->client, $this->board, $this->card, $comment]), ['body' => 'Hacked'])->assertForbidden();
        $this->actingAs($admin)->patch(route('client.boards.cards.comments.update', [$this->client, $this->board, $this->card, $comment]), ['body' => 'Hacked'])->assertForbidden();

        $this->assertSame('First thoughts', $comment->fresh()->body);
    }

    public function test_the_author_or_an_administrator_deletes_a_comment_but_other_members_cannot(): void
    {
        $first = $this->comment();
        $second = $this->comment();
        $admin = Membership::factory()->admin()->for($this->client)->create()->user;

        $this->actingAs($this->colleague)->delete(route('client.boards.cards.comments.destroy', [$this->client, $this->board, $this->card, $first]))->assertForbidden();
        $this->assertNotSoftDeleted($first);

        $this->actingAs($this->author)->delete(route('client.boards.cards.comments.destroy', [$this->client, $this->board, $this->card, $first]))
            ->assertSessionHas('status', 'Comment deleted.');
        $this->assertSoftDeleted($first);

        $this->actingAs($admin)->delete(route('client.boards.cards.comments.destroy', [$this->client, $this->board, $this->card, $second]));
        $this->assertSoftDeleted($second);
    }

    public function test_only_allowed_actions_are_offered(): void
    {
        $this->comment(by: $this->colleague);

        $this->actingAs($this->author)->get(route('client.boards.cards.show', [$this->client, $this->board, $this->card]))
            ->assertDontSee('Save comment')
            ->assertDontSee('Delete<span class="sr-only"> comment</span>', false);
    }

    public function test_deleted_comments_disappear_from_the_timeline(): void
    {
        $this->comment(body: 'Gone soon')->delete();

        $this->actingAs($this->author)->get(route('client.boards.cards.show', [$this->client, $this->board, $this->card]))
            ->assertDontSee('Gone soon');
    }

    public function test_a_comment_on_another_card_gets_404(): void
    {
        $elsewhere = CardComment::factory()->for(Card::factory()->for(Swimlane::factory()->for($this->board)))->create(['user_id' => $this->author->id, 'body' => 'Other card']);

        $this->actingAs($this->author)->patch(route('client.boards.cards.comments.update', [$this->client, $this->board, $this->card, $elsewhere]), ['body' => 'Moved here'])->assertNotFound();
        $this->actingAs($this->author)->delete(route('client.boards.cards.comments.destroy', [$this->client, $this->board, $this->card, $elsewhere]))->assertNotFound();

        $this->assertSame('Other card', $elsewhere->fresh()->body);
    }

    public function test_archived_boards_and_cards_take_no_comments(): void
    {
        $archivedCard = Card::factory()->for($this->card->swimlane)->archived()->create();
        $this->actingAs($this->author)->post(route('client.boards.cards.comments.store', [$this->client, $this->board, $archivedCard]), ['body' => 'Hi'])->assertNotFound();

        $this->board->forceFill(['archived_at' => now()])->save();
        $this->actingAs($this->author)->post(route('client.boards.cards.comments.store', [$this->client, $this->board, $this->card]), ['body' => 'Hi'])->assertForbidden();

        $this->assertSame(0, CardComment::count());
    }
}
