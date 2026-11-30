<?php

namespace Tests\Feature;

use App\Mail\CardChangesDigestMail;
use App\Mail\CardCommentedMail;
use App\Mail\CardMovedMail;
use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The emails sent to a card's followers (ADR-26).
 */
class CardFollowerMailTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Board $board;

    private Card $card;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->create(['name' => 'Acme Design', 'slug' => 'acme']);
        $this->board = Board::factory()->for($this->client)->create(['name' => 'Website']);
        $this->card = Card::factory()->for(Swimlane::factory()->for($this->board)->state(['name' => 'Doing']))->create(['title' => 'Write brief']);
    }

    private function cardUrl(): string
    {
        return route('client.boards.cards.show', ['client' => $this->client, 'board' => $this->board, 'card' => $this->card]);
    }

    public function test_the_move_email_names_the_card_the_swimlanes_and_who_moved_it(): void
    {
        $mail = new CardMovedMail($this->card, User::factory()->make(['name' => 'Lerato Dlamini']), 'To do', 'Doing');

        $mail->assertHasSubject('"Write brief" moved to Doing');
        $mail->assertSeeInText('Lerato Dlamini moved **Write brief** from To do to **Doing**.');
        $mail->assertSeeInText('Board: Website');
        $mail->assertSeeInText('because you follow this card');
        $mail->assertSeeInHtml($this->cardUrl());
    }

    public function test_the_comment_email_carries_the_comment_without_turning_it_into_links_or_html(): void
    {
        $mail = new CardCommentedMail($this->card, User::factory()->make(['name' => 'Aisha Patel']), 'See [this](https://example.com) <b>now</b>');

        $mail->assertHasSubject('Aisha Patel commented on "Write brief"');
        $mail->assertSeeInText('Aisha Patel commented on **Write brief** in Website (Acme Design):');
        $mail->assertSeeInHtml($this->cardUrl().'#comments');
        $mail->assertSeeInHtml('See [this](https://example.com)', false);
        $mail->assertDontSeeInHtml('href="https://example.com"', false);
        $mail->assertDontSeeInHtml('<b>now</b>', false);
    }

    public function test_the_digest_email_lists_the_changes(): void
    {
        $mail = new CardChangesDigestMail($this->card, [
            ['who' => 'Lerato Dlamini', 'what' => 'changed the description', 'at' => '30 Nov 2026, 10:00'],
            ['who' => 'Sipho Nkosi', 'what' => 'added the label Urgent', 'at' => '30 Nov 2026, 10:05'],
        ]);

        $mail->assertHasSubject('2 changes to "Write brief"');
        $mail->assertSeeInText('**Write brief** in Website (Acme Design), now in Doing:');
        $mail->assertSeeInOrderInText(['30 Nov 2026, 10:00: Lerato Dlamini changed the description', '30 Nov 2026, 10:05: Sipho Nkosi added the label Urgent']);
        $mail->assertSeeInHtml($this->cardUrl());
    }

    public function test_a_digest_with_one_change_says_so(): void
    {
        $mail = new CardChangesDigestMail($this->card, [['who' => 'Lerato Dlamini', 'what' => 'archived this card', 'at' => '30 Nov 2026, 10:00']]);

        $mail->assertHasSubject('1 change to "Write brief"');
    }

    public function test_the_move_and_comment_emails_are_queued_and_wait_for_the_transaction(): void
    {
        $user = User::factory()->create();

        foreach ([new CardMovedMail($this->card, $user, 'To do', 'Doing'), new CardCommentedMail($this->card, $user, 'Hi')] as $mail) {
            $this->assertInstanceOf(ShouldQueue::class, $mail);
            $this->assertTrue($mail->afterCommit);
        }

        $this->assertInstanceOf(ShouldQueue::class, new CardChangesDigestMail($this->card, []));
    }
}
