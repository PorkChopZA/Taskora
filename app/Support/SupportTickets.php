<?php

namespace App\Support;

use App\Enums\TicketAuthor;
use App\Enums\TicketCategory;
use App\Enums\TicketMessageKind;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Mail\NewSupportTicketMail;
use App\Mail\SupportTicketAssignedMail;
use App\Mail\SupportTicketClientRepliedMail;
use App\Mail\SupportTicketUpdatedMail;
use App\Models\Client;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;

/**
 * The only place that changes support tickets (ADR-31, ported from Ideas2Web's ADR-49, ADR-50 and ADR-53):
 * opening them, comments, internal notes, stages, assignment, category and priority. Each change writes its
 * timeline entry and sends its emails here, so no controller can forget either. Callers check access first
 * (SupportTicketPolicy); this class checks who is writing, so a mistake there can't post as the wrong side.
 */
class SupportTickets
{
    /**
     * Someone in the client opens a ticket; their message is its first comment. Every platform administrator
     * is emailed.
     */
    public function open(Client $client, User $opener, string $subject, TicketCategory $category, string $message): SupportTicket
    {
        if ($opener->roleIn($client) === null) {
            throw new InvalidArgumentException('Only a member of the client can open a support ticket for it.');
        }

        $ticket = DB::transaction(function () use ($client, $opener, $subject, $category, $message): SupportTicket {
            $ticket = (new SupportTicket)->forceFill([
                'client_id' => $client->getKey(),
                'opened_by' => $opener->getKey(),
                'subject' => trim($subject),
                'category' => $category,
                'status' => TicketStatus::New,
                'priority' => TicketPriority::Normal,
                'last_activity_at' => now(),
            ]);
            $ticket->save();

            $this->entry($ticket, $opener, TicketAuthor::Client, TicketMessageKind::Comment, body: trim($message));

            return $ticket;
        });

        $this->mail($this->admins(), fn (): Mailable => new NewSupportTicketMail($ticket, $opener, trim($message)));

        return $ticket;
    }

    /**
     * A comment from the client's side or a platform administrator. A completed ticket takes no comments: the
     * stage is read under a row lock, so none slips in while the ticket is being completed. A client comment
     * emails the assigned administrator, or every administrator while unassigned; an administrator's comment
     * emails the person who opened the ticket.
     *
     * @throws TicketCompleted
     */
    public function comment(SupportTicket $ticket, User $author, string $body): SupportTicketMessage
    {
        $side = $this->sideOf($ticket, $author);
        $body = trim($body);

        $message = DB::transaction(function () use ($ticket, $author, $side, $body): SupportTicketMessage {
            $locked = SupportTicket::query()->withoutGlobalScopes()->whereKey($ticket->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->isCompleted()) {
                throw new TicketCompleted;
            }

            $message = $this->entry($ticket, $author, $side, TicketMessageKind::Comment, body: $body);
            $ticket->forceFill([
                'last_activity_at' => now(),
                // A client comment stays unread until an administrator opens the ticket.
                ...($side === TicketAuthor::Client ? ['admin_unread' => true] : []),
                ...$this->unseenByOpenerUnless($ticket, $author),
            ])->save();

            return $message;
        });

        if ($side === TicketAuthor::Client) {
            $assignee = $ticket->assigned_to === null ? null : User::query()->whereKey($ticket->assigned_to)->where('is_platform_admin', true)->first();
            $this->mail($assignee === null ? $this->admins() : collect([$assignee]), fn (): Mailable => new SupportTicketClientRepliedMail($ticket, $author, $body));
        } else {
            $this->mailOpener($ticket, fn (): Mailable => new SupportTicketUpdatedMail($ticket, null, $body));
        }

        return $message;
    }

    /**
     * An administrators-only note. Nobody is emailed, and it changes neither the stage nor the last activity. It
     * works on completed tickets.
     */
    public function note(SupportTicket $ticket, User $admin, string $body): SupportTicketMessage
    {
        $this->mustBeAdmin($admin);

        return $this->entry($ticket, $admin, TicketAuthor::Admin, TicketMessageKind::Note, body: trim($body));
    }

    /**
     * An administrator moves the ticket to another stage, and the person who opened it is emailed. Returns false
     * when it was already at that stage.
     */
    public function changeStatus(SupportTicket $ticket, User $admin, TicketStatus $to): bool
    {
        $this->mustBeAdmin($admin);

        if ($ticket->status === $to) {
            return false;
        }

        DB::transaction(function () use ($ticket, $admin, $to): void {
            $ticket->forceFill([
                ...$this->unseenByOpenerUnless($ticket, $admin),
                'status' => $to,
                'viewed_at' => $ticket->viewed_at ?? ($to === TicketStatus::New ? null : now()),
                'completed_at' => $to === TicketStatus::Completed ? now() : null,
                'last_activity_at' => now(),
            ])->save();

            $this->entry($ticket, $admin, TicketAuthor::Admin, TicketMessageKind::Status, status: $to);
        });

        $this->mailOpener($ticket, fn (): Mailable => new SupportTicketUpdatedMail($ticket, $to, null));

        return true;
    }

    /**
     * The first time an administrator opens a new ticket, it becomes Viewed.
     */
    public function markViewed(SupportTicket $ticket, User $admin): void
    {
        if ($ticket->status === TicketStatus::New) {
            $this->changeStatus($ticket, $admin, TicketStatus::Viewed);
        }
    }

    /**
     * The person who opened the ticket is looking at it, so it is seen as it is now. Anyone else looking at it
     * (the client's administrators) changes nothing.
     */
    public function markSeenByOpener(SupportTicket $ticket, User $viewer): void
    {
        if ($ticket->hasUnseenChangesFor($viewer)) {
            $ticket->forceFill(['opener_seen' => true])->save();
        }
    }

    /**
     * An administrator opened the ticket, so the client's replies are read, for every administrator.
     */
    public function markReadByAdmin(SupportTicket $ticket): void
    {
        if ($ticket->admin_unread) {
            $ticket->forceFill(['admin_unread' => false])->save();
        }
    }

    /**
     * Assign the ticket to a platform administrator, or unassign it (null). The timeline gets an
     * administrators-only entry, and an administrator assigned by someone else is emailed. Returns false when
     * nothing changed.
     */
    public function assign(SupportTicket $ticket, User $admin, ?User $assignee): bool
    {
        $this->mustBeAdmin($admin);

        if ($assignee !== null && ! $assignee->is_platform_admin) {
            throw new InvalidArgumentException('A support ticket can only be assigned to a platform administrator.');
        }

        if ($ticket->assigned_to === $assignee?->getKey()) {
            return false;
        }

        DB::transaction(function () use ($ticket, $admin, $assignee): void {
            $ticket->forceFill(['assigned_to' => $assignee?->getKey()])->save();
            $this->entry($ticket, $admin, TicketAuthor::Admin, TicketMessageKind::Assignment, assignee: $assignee);
        });

        if ($assignee !== null && ! $assignee->is($admin)) {
            $this->mail(collect([$assignee]), fn (): Mailable => new SupportTicketAssignedMail($ticket, $admin));
        }

        return true;
    }

    /**
     * An administrator changes the category or the priority.
     */
    public function classify(SupportTicket $ticket, User $admin, TicketCategory $category, TicketPriority $priority): void
    {
        $this->mustBeAdmin($admin);

        $ticket->forceFill([
            'category' => $category,
            'priority' => $priority,
            // The client sees the category but never the priority.
            ...($ticket->category !== $category ? $this->unseenByOpenerUnless($ticket, $admin) : []),
        ])->save();
    }

    /**
     * A change the person who opened the ticket can see, made by someone else, is unseen until they look
     * (opener_seen). Internal notes, assignment and priority are never shown to them, so they don't count.
     *
     * @return array<string, bool>
     */
    private function unseenByOpenerUnless(SupportTicket $ticket, User $actor): array
    {
        return $ticket->opened_by === $actor->getKey() ? [] : ['opener_seen' => false];
    }

    private function entry(SupportTicket $ticket, User $user, TicketAuthor $author, TicketMessageKind $kind, ?string $body = null, ?TicketStatus $status = null, ?User $assignee = null): SupportTicketMessage
    {
        $message = (new SupportTicketMessage)->forceFill([
            'client_id' => $ticket->client_id,
            'support_ticket_id' => $ticket->getKey(),
            'user_id' => $user->getKey(),
            'author' => $author,
            'kind' => $kind,
            'body' => $body,
            'status' => $status,
            'assignee_id' => $assignee?->getKey(),
        ]);
        $message->save();

        return $message;
    }

    /**
     * Platform administrators write as the administrators; anyone else must be able to see the ticket.
     */
    private function sideOf(SupportTicket $ticket, User $user): TicketAuthor
    {
        if ($user->is_platform_admin) {
            return TicketAuthor::Admin;
        }

        if ($user->can('view', $ticket)) {
            return TicketAuthor::Client;
        }

        throw new InvalidArgumentException('Only people who can see a support ticket can comment on it.');
    }

    private function mustBeAdmin(User $user): void
    {
        if (! $user->is_platform_admin) {
            throw new InvalidArgumentException('Only a platform administrator can do that to a support ticket.');
        }
    }

    /**
     * @return Collection<int, User>
     */
    private function admins(): Collection
    {
        return User::query()->where('is_platform_admin', true)->get();
    }

    /**
     * The person who opened the ticket, while they can still see it (they may have left the client).
     *
     * @param  callable(): Mailable  $mailable
     */
    private function mailOpener(SupportTicket $ticket, callable $mailable): void
    {
        $opener = $ticket->opened_by === null ? null : User::query()->find($ticket->opened_by);

        if ($opener !== null && $opener->can('view', $ticket)) {
            $this->mail(collect([$opener]), $mailable);
        }
    }

    /**
     * A fresh mailable for each person: a queued mailable keeps every address it was sent to.
     *
     * @param  Collection<int, User>  $users
     * @param  callable(): Mailable  $mailable
     */
    private function mail(Collection $users, callable $mailable): void
    {
        $users->each(fn (User $user) => Mail::to($user)->queue($mailable()));
    }
}
