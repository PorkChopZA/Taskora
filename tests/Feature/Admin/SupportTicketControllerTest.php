<?php

namespace Tests\Feature\Admin;

use App\Enums\TicketCategory;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Mail\NewSupportTicketMail;
use App\Mail\SupportTicketAssignedMail;
use App\Mail\SupportTicketClientRepliedMail;
use App\Mail\SupportTicketUpdatedMail;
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
 * The platform administrators' Support pages (ADR-31): the queue, replies, internal notes, stages, assignment,
 * category and priority.
 */
class SupportTicketControllerTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private User $member;

    private User $admin;

    private SupportTicket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->client = Client::factory()->create(['name' => 'Acme Design']);
        $this->member = Membership::factory()->for($this->client)->create()->user;
        $this->admin = User::factory()->platformAdmin()->create(['name' => 'Pat Platform']);
        $this->ticket = app(SupportTickets::class)->open($this->client, $this->member, 'Cannot move cards', TicketCategory::Boards, 'Dragging does nothing.');
    }

    public function test_only_platform_administrators_reach_the_support_queue(): void
    {
        $this->actingAs($this->member)->get(route('admin.support.index'))->assertForbidden();
        $this->actingAs($this->member)->get(route('admin.support.show', $this->ticket))->assertForbidden();
        $this->actingAs($this->member)->post(route('admin.support.status', $this->ticket), ['status' => 'completed'])->assertForbidden();
    }

    public function test_the_queue_lists_every_clients_tickets_urgent_first_and_filters(): void
    {
        $other = Client::factory()->create(['name' => 'Bayside Books']);
        $otherTicket = app(SupportTickets::class)->open($other, Membership::factory()->for($other)->create()->user, 'Invite email missing', TicketCategory::Members, 'Hi');
        app(SupportTickets::class)->classify($otherTicket, $this->admin, TicketCategory::Members, TicketPriority::Urgent);

        $this->actingAs($this->admin)->get(route('admin.support.index'))
            ->assertOk()
            ->assertSeeInOrder(['Invite email missing', 'Cannot move cards'])
            ->assertSee('Bayside Books')
            ->assertSee('Open (2)');

        $this->actingAs($this->admin)->get(route('admin.support.index', ['category' => 'boards']))
            ->assertSee('Cannot move cards')->assertDontSee('Invite email missing');
        $this->actingAs($this->admin)->get(route('admin.support.index', ['assigned' => 'mine']))
            ->assertDontSee('Cannot move cards');
    }

    public function test_opening_a_new_ticket_marks_it_viewed_once_and_emails_the_opener(): void
    {
        $this->actingAs($this->admin)->get(route('admin.support.show', $this->ticket))->assertOk()->assertSee('Dragging does nothing.');
        $this->actingAs($this->admin)->get(route('admin.support.show', $this->ticket))->assertOk();

        $ticket = $this->ticket->fresh();
        $this->assertSame(TicketStatus::Viewed, $ticket->status);
        $this->assertNotNull($ticket->viewed_at);
        $this->assertSame(1, SupportTicketMessage::query()->withoutGlobalScopes()->where('kind', 'status')->count());
        Mail::assertQueued(SupportTicketUpdatedMail::class, 1);
        Mail::assertQueued(SupportTicketUpdatedMail::class, fn ($mail) => $mail->hasTo($this->member->email) && $mail->status === TicketStatus::Viewed);
    }

    public function test_a_reply_emails_the_opener_and_marks_it_unseen_by_them(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.support.comment', $this->ticket), ['body' => 'Try a hard refresh.'])
            ->assertRedirect(route('admin.support.show', $this->ticket));

        $this->assertFalse($this->ticket->fresh()->opener_seen);
        Mail::assertQueued(SupportTicketUpdatedMail::class, fn ($mail) => $mail->hasTo($this->member->email) && $mail->commentBody === 'Try a hard refresh.');
    }

    public function test_an_internal_note_emails_nobody_and_works_on_completed_tickets(): void
    {
        app(SupportTickets::class)->changeStatus($this->ticket, $this->admin, TicketStatus::Completed);
        Mail::fake();

        $this->actingAs($this->admin)
            ->post(route('admin.support.comment', $this->ticket), ['body' => 'Closed after a call.', 'internal' => '1'])
            ->assertSessionHas('status', 'Internal note added. The client doesn\'t see it.');

        $this->actingAs($this->admin)
            ->post(route('admin.support.comment', $this->ticket), ['body' => 'A reply'])
            ->assertSessionHasErrors('body');

        $this->assertSame(1, SupportTicketMessage::query()->withoutGlobalScopes()->where('kind', 'note')->count());
        Mail::assertNothingQueued();
    }

    public function test_stages_move_both_ways_and_completion_is_recorded(): void
    {
        $this->actingAs($this->admin)->post(route('admin.support.status', $this->ticket), ['status' => 'completed'])
            ->assertSessionHas('status', 'Moved to Completed. The person who opened the ticket was emailed.');
        $this->assertNotNull($this->ticket->fresh()->completed_at);

        $this->actingAs($this->admin)->post(route('admin.support.status', $this->ticket), ['status' => 'in_progress']);
        $ticket = $this->ticket->fresh();
        $this->assertSame(TicketStatus::InProgress, $ticket->status);
        $this->assertNull($ticket->completed_at);

        $this->actingAs($this->admin)->post(route('admin.support.status', $this->ticket), ['status' => 'closed'])->assertSessionHasErrors('status');
    }

    public function test_assigning_to_another_administrator_emails_them_and_only_administrators_can_be_assigned(): void
    {
        $colleague = User::factory()->platformAdmin()->create(['name' => 'Chris Colleague']);

        $this->actingAs($this->admin)->post(route('admin.support.assign', $this->ticket), ['assignee' => $colleague->id])
            ->assertSessionHas('status', 'Assigned to Chris Colleague.');
        Mail::assertQueued(SupportTicketAssignedMail::class, fn ($mail) => $mail->hasTo($colleague->email));

        $this->actingAs($this->admin)->post(route('admin.support.assign', $this->ticket), ['assignee' => $this->member->id])
            ->assertSessionHasErrors('assignee');

        $this->actingAs($this->admin)->post(route('admin.support.assign', $this->ticket), ['assignee' => $this->admin->id]);
        Mail::assertQueued(SupportTicketAssignedMail::class, 1);

        $this->actingAs($this->admin)->post(route('admin.support.assign', $this->ticket), ['assignee' => ''])
            ->assertSessionHas('status', 'Ticket unassigned.');
        $this->assertNull($this->ticket->fresh()->assigned_to);
        $this->actingAs($this->admin)->get(route('admin.support.show', $this->ticket))->assertSee('assigned the ticket to Chris Colleague');
    }

    public function test_category_and_priority_are_changed_by_administrators(): void
    {
        $this->actingAs($this->admin)->patch(route('admin.support.classify', $this->ticket), ['category' => 'account', 'priority' => 'high'])
            ->assertRedirect(route('admin.support.show', $this->ticket));

        $ticket = $this->ticket->fresh();
        $this->assertSame([TicketCategory::Account, TicketPriority::High], [$ticket->category, $ticket->priority]);
    }

    public function test_a_deleted_clients_tickets_are_hidden(): void
    {
        $this->client->delete();

        $this->actingAs($this->admin)->get(route('admin.support.index'))->assertOk()->assertDontSee('Cannot move cards');
        $this->actingAs($this->admin)->get(route('admin.support.show', $this->ticket))->assertNotFound();
    }

    public function test_the_sidebar_counts_new_tickets_for_administrators(): void
    {
        $this->actingAs($this->admin)->get(route('admin.support.index'))->assertSee('1<span class="sr-only"> new</span>', false);
    }

    public function test_the_emails_render_with_links_to_each_side_and_escape_what_people_typed(): void
    {
        $this->ticket->forceFill(['subject' => 'See [here](https://evil.test)'])->save();

        $opened = (new NewSupportTicketMail($this->ticket, $this->member, 'Line one'))->render();
        $this->assertStringContainsString(route('admin.support.show', $this->ticket), $opened);
        $this->assertStringContainsString('Acme Design', $opened);
        $this->assertStringNotContainsString('href="https://evil.test"', $opened);

        $replied = (new SupportTicketClientRepliedMail($this->ticket, $this->member, 'Any news?'))->render();
        $this->assertStringContainsString('Any news?', $replied);

        $completed = (new SupportTicketUpdatedMail($this->ticket, TicketStatus::Completed, null))->render();
        $this->assertStringContainsString(route('client.support.show', [$this->client, $this->ticket]), $completed);
        $this->assertStringContainsString('open a new ticket', $completed);
        $this->assertStringNotContainsString('Pat Platform', $completed);

        $assigned = (new SupportTicketAssignedMail($this->ticket, $this->admin))->render();
        $this->assertStringContainsString('Pat Platform assigned', $assigned);
    }

    public function test_support_prune_deletes_tickets_completed_over_a_year_ago(): void
    {
        $old = SupportTicket::factory()->for($this->client)->completed()->create(['completed_at' => now()->subMonths(13)]);
        $recent = SupportTicket::factory()->for($this->client)->completed()->create(['completed_at' => now()->subMonths(11)]);

        $this->artisan('support:prune')->expectsOutput('Deleted 1 completed support ticket.')->assertSuccessful();

        $this->assertModelMissing($old);
        $this->assertModelExists($recent);
        $this->assertModelExists($this->ticket);
    }
}
