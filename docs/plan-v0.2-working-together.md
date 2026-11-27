# Taskora plan v0.2: working together

Date: 2026-11-27
Status: Approved by Charl on 2026-11-27; all four phases done on 2026-11-27. The decisions it relies on are ADR-9 to ADR-14 in `.brain/decisions/`, all Accepted and implemented.

## 1. Why this phase

v0.1 (`docs/plan-v0.1-multi-tenant-kanban.md`) delivered the multi-tenant Kanban app: clients, invitations, boards, swimlanes, cards, drag and drop and a real Overview. A team can use it today, but three gaps stop it working as a team tool:

1. **Accounts can't look after themselves.** Nobody can reset a forgotten password or change their own name or password. An invited person who forgets their password is locked out.
2. **Dates are UTC.** "Overdue" and "due this week" use the UTC date, and times show in UTC. In South Africa a card due today turns overdue at 02:00.
3. **Cards have no owner and no conversation.** You can't say who is doing a card, see your own work in one place, discuss a card, or see what happened to it. The sidebar's **My tasks** item is still a placeholder, and the Overview can only show "recently updated", not "recently moved".

v0.2 closes these gaps. Labels and checklists come last, so they can be dropped if time is short.

## 2. What we build on

Everything in v0.1 stays: ADR-1 to ADR-8, the tenancy rules (ADR-5: `client_id` on every client-owned table, `BelongsToClient`, 404 to outsiders, an isolation test for every client route), the theme (ADR-4) and the project brain. The default `password_reset_tokens` table already exists from Laravel's users migration.

## 3. Key decisions (all accepted)

| ADR | Decision proposed | Main alternative |
|---|---|---|
| ADR-9 | **Password reset and account settings with Laravel's built-in password broker**: "Forgot your password?" on the sign-in page, an emailed link valid 60 minutes, and an **Account** page to change name, password and time zone. No new package. | Laravel Fortify for these flows |
| ADR-10 | **Store UTC, show local**: each user has an IANA time zone (default `Africa/Johannesburg`). Times display in it, and "today", "overdue" and "due this week" use the user's own date. Due dates stay plain dates. | One time zone per client |
| ADR-11 | **Assignees**: a card can have several assignees, all current members of its client. A **My tasks** page lists your assigned cards across the client's boards, and the Overview gets "Assigned to me". Removing someone from a client unassigns them. Being assigned by someone else sends an email. | One assignee per card |
| ADR-12 | **Comments and a card activity log in Taskora's own tables**: comments by members (editable and deletable by their author), and an append-only activity log written in the same transaction as each change (created, moved, renamed, assigned, due date changed, archived, restored, commented). Shown on the card panel; drives "recently moved" on the Overview. | The `spatie/laravel-activitylog` package |
| ADR-13 | **Labels and checklists**: labels per board, with a fixed set of eight theme colours; each card can have several labels, and one checklist with ordered items that can be ticked. Card faces show labels and checklist progress (for example 2/5). | Labels shared across the whole client |
| ADR-14 | **Keep the browser check in the repo**: the Playwright drag-and-drop check (KN-8) moves to `tests/Browser/`, run with one documented `docker run` command. It's not part of `php artisan test`. | Laravel Dusk, or keep it out of the repo |

## 4. Phases

Each phase ends with feature tests passing, Pint clean, a release note, and a working screen checked in the running app. Every new client route is added to the tenant isolation test. A phase starts only after its ADRs are accepted.

### Phase 7: Accounts and time zones (ADR-9, ADR-10, ADR-14)
Status: done on 2026-11-27 (branch `feature/phase-7-accounts`, see REL-16). The browser check creates and deletes its own data with `php artisan taskora:browser-fixture` (local and testing only).

- "Forgot your password?" on the sign-in page; email with a reset link (60 minutes, single use); a reset form. Same message whether or not the email has an account. Rate-limited.
- **Account** page (`/account`, linked from the user block in the sidebar): change name; change password (current password required); choose a time zone from a list.
- `users.timezone` (IANA name, default `Africa/Johannesburg`). Dates and times shown in the user's zone; "today", "overdue" and "due this week" computed in it. Remove the "UTC" labels.
- `tests/Browser/` with the drag-and-drop check from KN-8, and a short README on how to run it.
- Tests: reset happy path, expired and reused tokens, unknown email gives the same answer, throttling; account updates and validation; overdue on either side of midnight in two time zones.

### Phase 8: Assignees and My tasks (ADR-11)
Status: done on 2026-11-27 (branch `feature/phase-8-assignees`, see REL-17).

- `card_assignees` table (`client_id`, `card_id`, `user_id`).
- Card panel: assign and unassign members; card faces show assignees' initials.
- **My tasks** (`/{client}/my-tasks`): your assigned active cards across the client's boards, grouped by due date (overdue, this week, later, no date), each linking to its card. The sidebar item goes live.
- Overview: "Needs attention" gains an **Assigned to me** tab.
- Removing someone from a client (or their leaving) removes their assignments in that client.
- When someone assigns another person, that person gets an email with a link to the card (queued; none for self-assignment or unassigning). Add a `queue` worker service to `docker-compose.yml` so queued mail is sent in development.
- Tests: only current members can be assigned; another client's user is refused; My tasks shows only your active cards in this client; the email goes only to someone assigned by another person.

### Phase 9: Comments and activity (ADR-12)
Status: done on 2026-11-27 (branch `feature/phase-9-comments-activity`, see REL-18). Moves are logged only between swimlanes, not reorders within one; removing someone from a client unassigns them without a card entry, since it isn't a card action.

- `card_comments` (`client_id`, `card_id`, `user_id`, `body`, `edited_at`, soft deletes) and `card_activities` (`client_id`, `board_id`, `card_id`, `user_id`, `type`, `data` JSON, `created_at`).
- Card panel: comment box and a combined timeline of comments and activity, newest first. Authors edit or delete their own comments; client administrators can delete any comment.
- Every card change writes an activity row in the same transaction: created, moved (from and to swimlane), renamed, description changed, due date set or cleared, assigned, unassigned, archived, restored, commented.
- Overview: "Recently updated" becomes **Recently moved**, from the activity log.
- Tests: each change writes exactly one activity row with the right data; comments are escaped (no HTML); only the author edits; isolation of comments and activity between boards and clients.

### Phase 10: Labels and checklists (ADR-13)
Status: done on 2026-11-27 (branch `feature/phase-10-labels-checklists`, see REL-19). Labels are managed on the board's Settings page (formerly Rename). Checklist items move up and down with buttons; reorders aren't logged.

- `labels` (`client_id`, `board_id`, `name`, `colour`), `card_label` pivot; `checklist_items` (`client_id`, `card_id`, `body`, `position`, `completed_at`).
- Board settings: add, rename, recolour and delete labels. Card panel: toggle labels; add, tick, reorder (gapped positions, ADR-7) and delete checklist items.
- Card faces show label colours and checklist progress. Activity rows for label and checklist changes.
- Tests: labels only from the card's own board; colours only from the fixed set; checklist order and progress.

## 5. Not in v0.2

Attachments (needs a storage decision), private boards, live updates (Laravel Reverb), search, two-factor sign-in, other email notifications (comments, due dates; the assignment email is in Phase 8), client self-sign-up and billing. Each needs its own plan and ADRs.

## 6. Security rules that apply throughout

- v0.1's rules stay: tenant routes return 404 to other clients; every client-owned row has `client_id`; every client route gets an isolation test.
- Password reset never reveals whether an email has an account. Reset tokens are hashed by Laravel's broker, expire after 60 minutes and are rate-limited. A reset signs out the user's other sessions.
- Changing your password needs your current password.
- Comment bodies are plain text, escaped on output; no HTML or Markdown rendering in v0.2.
- Assignees, labels and checklist items are checked to belong to the same client and board as the card.
- The activity log is append-only: no route edits or deletes it.

## 7. Questions

Answered by Charl on 2026-11-27: Q6 (keep 7 → 8 → 9 → 10), Q7 (yes, email when assigned, in Phase 8) and Q8 (authors or client administrators delete comments). Q9 follows the plan's default until someone asks otherwise.

- **Q6. Order.** Answered: 7 → 8 → 9 → 10.
- **Q7. Email when assigned.** Answered: yes, in Phase 8, when someone else assigns you (ADR-11).
- **Q8. Who deletes comments.** Answered: authors delete their own; client administrators (and platform administrators) delete any (ADR-12).
- **Q9. Default time zone.** The plan uses `Africa/Johannesburg` for everyone until they change it. Should new users get the time zone of the person who invited them instead?
