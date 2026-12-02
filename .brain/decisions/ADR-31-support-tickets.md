# ADR: Support tickets from client people to the platform administrators

- Created: 2026-12-02 22:44 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: None

## Context
Charl asked for the ticketing system in Ideas2Web to be built here, so that client administrators and client members can open tickets for the platform administrators.

How Ideas2Web does it (its ADR-49, ADR-50 and ADR-53; `app/Tickets/SupportTickets.php`):
- A ticket has a subject, a category and a timeline. The opener's first message is the first comment.
- Four stages: New, Viewed, In progress and Completed. A ticket becomes Viewed the first time an administrator opens it; administrators set the rest, and can reopen a ticket.
- A completed ticket takes no comments from anyone; the customer opens a new ticket instead.
- Administrators also get internal notes (never shown to customers), assignment to one administrator, a priority (Low, Normal, High, Urgent) and the right to change the category.
- Unread flags on both sides: a reply stays marked until the other side opens the ticket.
- Emails, all queued: a new ticket goes to every administrator; a customer comment goes to the assigned administrator, or to every administrator while unassigned; an administrator's comment or stage change goes to the customer; assigning a ticket to someone else emails them.
- One class (`SupportTickets`) makes every change, writes the timeline entry and sends the emails, so no controller can forget either.
- Completed tickets are deleted 12 months after completion by a daily `support:prune`.
- Screenshots (up to 3 per comment) go through Ideas2Web's image pipeline.

What is different here:
- Customers are clients with members in two roles, Admin and Member (ADR-6), instead of one business owner.
- IDs are UUIDs; cards have random 8-digit numbers so addresses are short and don't reveal counts (ADR-18).
- Every client-owned table has `client_id` and `BelongsToClient` (ADR-5); abilities are Gates and policies (ADR-6).
- Members of a suspended client are shown the suspended page on every client page (`SetCurrentClient`).
- The client sidebar already has a planned, dimmed "Support" item (`resources/views/components/sidebar/nav.blade.php`).
- English only; Blade pages, not Inertia.
- There is no image pipeline: the app container has no GD or Imagick, and `composer.json` has no image library. Ideas2Web has an admin audit log; i2wT has none.

## Options considered
1. **Port Ideas2Web's tickets, adapted to clients (proposed).**
   - Advantages: a design that is already proven and that Charl knows; one place for support with history for both sides.
   - Disadvantages: four new tables and two new sections to maintain.
2. **Email only:** a form that emails the administrators.
   - Advantages: almost nothing to build.
   - Disadvantages: no stages, no history, nothing for customers to check.
3. **An outside help desk** (for example Zendesk).
   - Advantages: rich features.
   - Disadvantages: a cost, a second login, and client data leaving the platform.

Who in a client sees which tickets:
- **A. Client administrators see all of the client's tickets; members see only the tickets they opened (proposed).** Members may report something about colleagues; administrators keep the overview.
- **B. Everyone in the client sees every ticket** (as Ideas2Web's owners do). Simplest, but members see each other's requests.
- **C. Everyone sees only their own.** Administrators lose the overview.

Screenshots:
- **X. Text only for now (proposed).** Screenshots get their own ADR, because they need the GD extension in both Docker images and an image library (a dependency change, which needs approval) to resize them and strip hidden photo details.
- **Y. Screenshots now**, adding GD and an image library in this change.

## Decision
Option 1, with A and X.

**Data** (UUID keys, `client_id` with `BelongsToClient`, cascading with the client):
- `support_tickets`: `client_id`, `number` (random 6-digit, unique, shown as "#123456", generated as card numbers are), `opened_by` (null on delete), `subject` (up to 150 characters), `category`, `status`, `priority` (default Normal), `assigned_to` (a platform administrator, null on delete), `opener_seen`, `admin_unread`, `viewed_at`, `completed_at`, `last_activity_at`, timestamps.
- `support_ticket_messages`: `client_id`, `support_ticket_id`, `user_id` (null on delete), `author` (`client` or `admin`), `kind` (`comment`, `status`, `note`, `assignment`), `body` (up to 5,000 characters), `status`, `assignee_id`, timestamps.

**Rules** (ported from Ideas2Web ADR-49, ADR-50, ADR-53):
- Only `App\Support\SupportTickets` opens tickets, comments, writes notes, changes stages, assigns and classifies; it writes the timeline and sends the emails.
- Stages: New → Viewed on an administrator's first visit; administrators set In progress and Completed, and can move a ticket back. A completed ticket takes no comments (checked under a row lock); internal notes still work.
- Categories, chosen by the person opening the ticket: Boards and cards, Members and access, Account and sign-in, Something else. Only administrators change it later.
- Priority, internal notes, assignment and assignment entries are for administrators only. A single class (`TicketTimeline`) leaves them out for client people, and tests check the page and the emails. Client people see administrators as "the support team".

**Seen by the opener** (Charl's change on 2026-12-02, before the first commit; replaces a `client_unread` flag that any client-side viewer cleared):
- `opener_seen` is 1 when the person who opened the ticket has seen it as it is now; it starts at 1.
- It goes to 0 when someone else makes a change the opener can see: a comment (by an administrator or by one of the client's administrators), a stage change (including New → Viewed) or a new category. Internal notes, assignment and priority never reach the opener, so they don't count.
- Only the opener opening the ticket sets it back to 1; a client administrator looking at a member's ticket doesn't.
- The opener's "Support" sidebar item shows how many of their tickets in that client are at 0, and the list marks each one.

**Who sees what (A):**
- Client administrators see and comment on all of their client's tickets; members see and comment on only the tickets they opened. Platform administrators see every ticket.
- A new `SupportTicketPolicy`; tickets are found through the client's own tickets (404 for another client's).

**Emails** (queued Mailables, as the card emails are):
- New ticket: every platform administrator.
- Client comment: the assigned administrator, or every platform administrator while unassigned.
- Administrator comment or stage change: the person who opened the ticket. The Completed email says to open a new ticket if they still need help.
- Assigned to someone else: that administrator.
- Emails never include internal notes.

**Pages:**
- Client: the sidebar's "Support" item becomes `/{client}/support` (Open and Completed tabs, an unread mark, a "New ticket" form) and `/{client}/support/{number}` (the timeline and a comment box). Opening a ticket is limited to 10 an hour per person and comments to 30 a minute.
- Support stays available to members of a **suspended** client: `SetCurrentClient` lets the support routes through, since that is when they most need help.
- Platform administration: a "Support" item in the sidebar's Platform section with the count of New tickets, `/admin/support` (filters: stage, assigned to me or unassigned, category, priority; Urgent and High first, then latest activity) and `/admin/support/{number}` (timeline, reply or internal-note box, stage buttons, assignee picker, category and priority).

**Retention:** a daily `support:prune` deletes tickets 12 months after they were completed, with their messages.

**Not included:** screenshots (X), an audit log, a link between follow-up tickets.

## Consequences
- Clients get one place to ask for help and can see where a request stands; administrators get one queue with assignment and priority.
- Members can't see each other's tickets, so a client administrator may not know a member has already asked about something.
- Without screenshots, people describe problems in words until the screenshot ADR is done.
- Administrators get one email per new ticket and per unassigned client comment; assigning tickets reduces this.

## Approval and evidence
Approved by Charl on 2026-12-02 (Claude Code session, answers "Admins all, members own", "Text only for now", "Full port", "Approve").
Implemented in: commit 045ec29.
