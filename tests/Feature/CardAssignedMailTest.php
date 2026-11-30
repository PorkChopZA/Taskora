<?php

namespace Tests\Feature;

use App\Mail\CardAssignedMail;
use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use App\Models\Swimlane;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CardAssignedMailTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_email_names_the_card_board_client_and_person_and_links_to_the_card(): void
    {
        $client = Client::factory()->create(['name' => 'Acme Design', 'slug' => 'acme']);
        $board = Board::factory()->for($client)->create(['name' => 'Website']);
        $card = Card::factory()->for(Swimlane::factory()->for($board)->state(['name' => 'To do']))->create(['title' => 'Write brief', 'due_on' => '2026-12-15']);
        $mail = new CardAssignedMail($card, User::factory()->make(['name' => 'Lerato Dlamini']));

        $mail->assertHasSubject('Lerato Dlamini assigned you to "Write brief"');
        $mail->assertSeeInText('Lerato Dlamini assigned you to **Write brief** in Acme Design.');
        $mail->assertSeeInText('Board: Website');
        $mail->assertSeeInText('Swimlane: To do');
        $mail->assertSeeInText('Due: 15 December 2026');
        $mail->assertSeeInHtml(route('client.boards.cards.show', ['client' => $client, 'board' => $board, 'card' => $card]));
    }

    public function test_the_email_header_shows_the_taskboard_logo_and_the_button_is_teal(): void
    {
        $card = Card::factory()->for(Swimlane::factory()->for(Board::factory()))->create();
        $mail = new CardAssignedMail($card, User::factory()->make());

        $mail->assertSeeInHtml(asset('images/taskboard-logo-email.png'), false);
        $mail->assertSeeInHtml('#0f766e', false);
    }

    public function test_the_email_is_queued_and_waits_for_the_transaction(): void
    {
        $mail = new CardAssignedMail(Card::factory()->create(), User::factory()->create());

        $this->assertInstanceOf(ShouldQueue::class, $mail);
        $this->assertTrue($mail->afterCommit);
    }
}
