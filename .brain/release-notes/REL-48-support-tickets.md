# Release note draft: Support tickets to the platform administrators

- Created: 2026-12-02 23:04 Africa/Johannesburg
- Version/build: unversioned
- Release type: Major
- Related PR/issue:
- Commit: 045ec29 (branch feature/board-access-and-admin-charts)

## User-visible change
- Inside a client, the sidebar's **Support** item (until now a dimmed, planned item) opens the client's Support page. Anyone in the client can open a ticket there with a subject, a category (Boards and cards, Members and access, Account and sign-in, Something else) and a message.
- Client administrators see all of their client's tickets; members see only the ones they opened. The page has Open and Completed tabs; each ticket shows its timeline and a comment box. Completed tickets take no more comments and point to opening a new one.
- The Support item shows how many of your tickets someone else has changed (a reply, a new stage or a new category) since you last looked, and the list marks them. Only opening the ticket yourself clears it.
- Members of a **suspended** client can still use Support; the suspended page has an "Ask for support" button.
- Platform administrators get **Support** under Platform, with the number of New tickets, and `/admin/support`: every client's tickets with filters for stage, assignee, category and priority, Urgent and High first. On a ticket they reply, add internal notes, change the stage, assign it to an administrator, and set the category and priority. A New ticket becomes Viewed when an administrator first opens it.
- The client side never sees internal notes, assignments, priority or administrators' names ("Support team").
- Emails (queued): a new ticket goes to every platform administrator; a client comment to the assigned administrator, or to all while unassigned; an administrator's reply or stage change to the person who opened the ticket; an assignment to the administrator assigned by someone else.
- Completed tickets are deleted 12 months after completion.

## Security/compatibility impact
- Permissions: new `SupportTicketPolicy`. New client routes `client.support.*` (tickets found through the client's own tickets, 404 for another client's; opening limited to 10 an hour, comments to 30 a minute). New `admin.support.*` routes behind the `manage-clients` gate. `SetCurrentClient` now lets `client.support.*` through for suspended clients.
- Migrations: two new tables, `support_tickets` and `support_ticket_messages`. Run `php artisan migrate --force` on deploy.
- Configuration (build or deploy steps): rebuild the front-end assets (part of the image build). The new daily `support:prune` (03:15, app time zone) only runs if something calls `php artisan schedule:run` every minute, and nothing does on the server yet (KN-20).
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed on branch feature/board-access-and-admin-charts (not merged or deployed). Full feature suite passed locally: 665 tests. New tests in `tests/Feature/Client/SupportTicketControllerTest.php` and `tests/Feature/Admin/SupportTicketControllerTest.php` cover who sees which tickets, cross-client 404s, hiding internal entries from the client side, the emails and their recipients, the completed-ticket rule, the opener's changed count, suspended clients, and `support:prune`. Two mutation checks (showing internal entries to clients; not clearing the opener's flag on view) each made a test fail. The pages were not checked in a browser, because that needs a platform administrator account and tickets.

## Customer release note (draft)
Need help? Open **Support** in the sidebar to send a ticket to the i2wT team. You can follow its progress, reply on the ticket, and see at a glance which of your tickets have news.
