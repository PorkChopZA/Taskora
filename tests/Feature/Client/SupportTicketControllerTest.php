<?php

namespace Tests\Feature\Client;

use App\Enums\TicketAuthor;
use App\Enums\TicketCategory;
use App\Enums\TicketMessageKind;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Mail\NewSupportTicketMail;
use App\Mail\SupportTicketClientRepliedMail;
use App\Models\Client;
use App\Models\Membership;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\User;
use App\Support\SupportTickets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * The client's Support pages (ADR-31): client administrators see all of the client's tickets, members only the
 * ones they opened; internal entries never reach the client's side.
 */
class SupportTicketControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private User $clientAdmin;

    private User $member;

    private User $platformAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->client = Client::factory()->create(['name' => 'Acme Design']);
        $this->clientAdmin = Membership::factory()->for($this->client)->admin()->for(User::factory()->state(['name' => 'Zanele Admin']))->create()->user;
        $this->member = Membership::factory()->for($this->client)->for(User::factory()->state(['name' => 'Aisha Patel']))->create()->user;
        $this->platformAdmin = User::factory()->platformAdmin()->create(['name' => 'Pat Platform']);
    }

    private function open(User $opener, string $subject = 'Cannot move cards'): SupportTicket
    {
        return app(SupportTickets::class)->open($this->client, $opener, $subject, TicketCategory::Boards, 'Dragging does nothing.');
    }

    public function test_a_member_opens_a_ticket_and_every_platform_administrator_is_emailed(): void
    {
        $secondAdmin = User::factory()->platformAdmin()->create();

        $response = $this->actingAs($this->member)->post(route('client.support.store', $this->client), [
            'subject' => '  Cannot move cards ',
            'category' => 'boards',
            'message' => "Dragging does nothing.\nSince this morning.",
        ]);

        $ticket = SupportTicket::query()->withoutGlobalScopes()->sole();
        $response->assertRedirect(route('client.support.show', [$this->client, $ticket]))
            ->assertSessionHas('status', "Ticket #{$ticket->number} was sent. We'll email you when it moves on.");

        $this->assertSame('Cannot move cards', $ticket->subject);
        $this->assertSame([$this->client->id, $this->member->id, TicketStatus::New, TicketCategory::Boards], [$ticket->client_id, $ticket->opened_by, $ticket->status, $ticket->category]);
        $this->assertGreaterThanOrEqual(SupportTicket::NUMBER_MIN, $ticket->number);

        $message = SupportTicketMessage::query()->withoutGlobalScopes()->sole();
        $this->assertSame([TicketAuthor::Client, TicketMessageKind::Comment, "Dragging does nothing.\nSince this morning."], [$message->author, $message->kind, $message->body]);

        Mail::assertQueued(NewSupportTicketMail::class, 2);
        Mail::assertQueued(NewSupportTicketMail::class, fn ($mail) => $mail->hasTo($this->platformAdmin->email));
        Mail::assertQueued(NewSupportTicketMail::class, fn ($mail) => $mail->hasTo($secondAdmin->email));
    }

    public function test_opening_a_ticket_is_validated(): void
    {
        $this->actingAs($this->member)
            ->post(route('client.support.store', $this->client), ['subject' => str_repeat('a', 151), 'category' => 'billing', 'message' => ''])
            ->assertSessionHasErrors(['subject', 'category', 'message']);

        $this->assertSame(0, SupportTicket::query()->withoutGlobalScopes()->count());
        Mail::assertNothingQueued();
    }

    public function test_members_see_only_their_own_tickets_and_client_administrators_see_all(): void
    {
        $mine = $this->open($this->member, 'Member ticket');
        $theirs = $this->open($this->clientAdmin, 'Admin ticket');

        $this->actingAs($this->member)->get(route('client.support.index', $this->client))
            ->assertOk()->assertSee('Member ticket')->assertDontSee('Admin ticket');
        $this->actingAs($this->member)->get(route('client.support.show', [$this->client, $theirs]))->assertForbidden();
        $this->actingAs($this->member)->post(route('client.support.comment', [$this->client, $theirs]), ['body' => 'Me too'])->assertForbidden();

        $this->actingAs($this->clientAdmin)->get(route('client.support.index', $this->client))
            ->assertOk()->assertSee('Member ticket')->assertSee('Admin ticket')->assertSee('Aisha Patel');
        $this->actingAs($this->clientAdmin)->get(route('client.support.show', [$this->client, $mine]))->assertOk();
    }

    public function test_another_clients_ticket_is_not_found_and_outsiders_get_404(): void
    {
        $other = Client::factory()->create();
        $otherAdmin = Membership::factory()->for($other)->admin()->create()->user;
        $foreign = app(SupportTickets::class)->open($other, $otherAdmin, 'Foreign', TicketCategory::Other, 'Hello');

        $this->actingAs($this->clientAdmin)->get(route('client.support.show', [$this->client, $foreign]))->assertNotFound();
        $this->actingAs($otherAdmin)->get(route('client.support.index', $this->client))->assertNotFound();
    }

    public function test_the_client_side_never_sees_internal_notes_assignments_priority_or_administrators_names(): void
    {
        $ticket = $this->open($this->member);
        $tickets = app(SupportTickets::class);
        $tickets->note($ticket, $this->platformAdmin, 'Secret: probably a JS error');
        $tickets->assign($ticket, $this->platformAdmin, $this->platformAdmin);
        $tickets->comment($ticket, $this->platformAdmin, 'We are looking into it.');

        $this->actingAs($this->member)->get(route('client.support.show', [$this->client, $ticket]))
            ->assertOk()
            ->assertSee('We are looking into it.')
            ->assertSee('Support team')
            ->assertDontSee('Secret: probably a JS error')
            ->assertDontSee('Internal')
            ->assertDontSee('Pat Platform')
            ->assertDontSee('Priority');
    }

    public function test_a_client_comment_emails_every_administrator_while_unassigned_then_only_the_assignee(): void
    {
        $secondAdmin = User::factory()->platformAdmin()->create();
        $ticket = $this->open($this->member);

        $this->actingAs($this->member)
            ->post(route('client.support.comment', [$this->client, $ticket]), ['body' => 'Any news?'])
            ->assertRedirect(route('client.support.show', [$this->client, $ticket]).'#reply');

        Mail::assertQueued(SupportTicketClientRepliedMail::class, 2);
        $this->assertTrue($ticket->fresh()->admin_unread);

        app(SupportTickets::class)->assign($ticket->fresh(), $this->platformAdmin, $secondAdmin);
        $this->actingAs($this->member)->post(route('client.support.comment', [$this->client, $ticket]), ['body' => 'Hello?']);

        Mail::assertQueued(SupportTicketClientRepliedMail::class, 3);
        Mail::assertQueued(SupportTicketClientRepliedMail::class, fn ($mail) => $mail->hasTo($secondAdmin->email) && $mail->commentBody === 'Hello?');
    }

    public function test_a_completed_ticket_takes_no_comments(): void
    {
        $ticket = $this->open($this->member);
        app(SupportTickets::class)->changeStatus($ticket, $this->platformAdmin, TicketStatus::Completed);

        $this->actingAs($this->member)
            ->post(route('client.support.comment', [$this->client, $ticket]), ['body' => 'One more thing'])
            ->assertSessionHasErrors(['body' => 'This ticket is completed, so it takes no more comments. Open a new ticket if you still need help.']);

        $this->assertSame(1, SupportTicketMessage::query()->withoutGlobalScopes()->where('kind', 'comment')->count());
        $this->actingAs($this->member)->get(route('client.support.show', [$this->client, $ticket]))->assertSee('open a new ticket');
    }

    /**
     * The opener's Support item counts their tickets that someone else changed since they last looked.
     */
    private function supportCountFor(User $user): string
    {
        $html = $this->actingAs($user)->get(route('client.my-tasks', $this->client))->assertOk()->getContent();

        return preg_match('/Support\s*<span[^>]*>(\d+)<span class="sr-only"> changed/', $html, $match) === 1 ? $match[1] : 'none';
    }

    public function test_a_new_ticket_is_seen_by_its_opener_and_their_own_comments_keep_it_seen(): void
    {
        $ticket = $this->open($this->member);
        $this->assertTrue($ticket->fresh()->opener_seen);

        $this->actingAs($this->member)->post(route('client.support.comment', [$this->client, $ticket]), ['body' => 'More detail']);

        $this->assertTrue($ticket->fresh()->opener_seen);
        $this->assertSame('none', $this->supportCountFor($this->member));
    }

    public function test_changes_by_someone_else_count_on_the_openers_support_item_until_they_look(): void
    {
        $first = $this->open($this->member, 'First');
        $second = $this->open($this->member, 'Second');
        $this->open($this->member, 'Untouched');
        $tickets = app(SupportTickets::class);

        $tickets->comment($first, $this->platformAdmin, 'Fixed.');
        $tickets->changeStatus($second, $this->platformAdmin, TicketStatus::InProgress);

        $this->assertFalse($first->fresh()->opener_seen);
        $this->assertSame('2', $this->supportCountFor($this->member));
        $list = $this->actingAs($this->member)->get(route('client.support.index', $this->client))->assertSee('Untouched')->getContent();
        $this->assertSame(2, substr_count($list, '(changed since you last looked)'));

        // Someone else looking at it, even the client's administrator, doesn't count as the opener seeing it.
        $this->actingAs($this->clientAdmin)->get(route('client.support.show', [$this->client, $first]))->assertOk();
        $this->assertFalse($first->fresh()->opener_seen);
        $this->assertSame('none', $this->supportCountFor($this->clientAdmin));

        $this->actingAs($this->member)->get(route('client.support.show', [$this->client, $first]))->assertOk();

        $this->assertTrue($first->fresh()->opener_seen);
        $this->assertSame('1', $this->supportCountFor($this->member));
    }

    public function test_a_client_administrators_comment_on_a_members_ticket_counts_as_a_change(): void
    {
        $ticket = $this->open($this->member);

        $this->actingAs($this->clientAdmin)->post(route('client.support.comment', [$this->client, $ticket]), ['body' => 'I see this too']);

        $this->assertFalse($ticket->fresh()->opener_seen);
    }

    public function test_an_administrator_opening_a_new_ticket_counts_as_a_change_because_it_becomes_viewed(): void
    {
        $ticket = $this->open($this->member);

        $this->actingAs($this->platformAdmin)->get(route('admin.support.show', $ticket))->assertOk();

        $this->assertFalse($ticket->fresh()->opener_seen);
    }

    public function test_changes_the_opener_cannot_see_do_not_count_but_a_new_category_does(): void
    {
        $ticket = $this->open($this->member);
        $tickets = app(SupportTickets::class);

        $tickets->note($ticket, $this->platformAdmin, 'Internal');
        $tickets->assign($ticket, $this->platformAdmin, $this->platformAdmin);
        $tickets->classify($ticket, $this->platformAdmin, TicketCategory::Boards, TicketPriority::Urgent);
        $this->assertTrue($ticket->fresh()->opener_seen);

        $tickets->classify($ticket->fresh(), $this->platformAdmin, TicketCategory::Account, TicketPriority::Urgent);
        $this->assertFalse($ticket->fresh()->opener_seen);
    }

    public function test_the_completed_tab_lists_completed_tickets(): void
    {
        $this->open($this->member, 'Still open');
        $done = $this->open($this->member, 'All done');
        app(SupportTickets::class)->changeStatus($done, $this->platformAdmin, TicketStatus::Completed);

        $this->actingAs($this->member)->get(route('client.support.index', [$this->client, 'tab' => 'completed']))
            ->assertOk()->assertSee('All done')->assertDontSee('Still open');
    }

    public function test_members_of_a_suspended_client_can_still_use_support_but_nothing_else(): void
    {
        $this->client->forceFill(['suspended_at' => now()])->save();

        $this->actingAs($this->member)->get(route('client.home', $this->client))->assertForbidden()->assertSee('Ask for support');
        $this->actingAs($this->member)->get(route('client.support.index', $this->client))->assertOk();
        $this->actingAs($this->member)
            ->post(route('client.support.store', $this->client), ['subject' => 'Why suspended?', 'category' => 'account', 'message' => 'Please help'])
            ->assertRedirect();

        $this->assertSame(1, SupportTicket::query()->withoutGlobalScopes()->count());
    }
}
