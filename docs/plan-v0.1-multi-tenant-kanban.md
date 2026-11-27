# Taskora plan v0.1: multi-tenant Kanban

Date: 2026-11-27
Status: Approved by Charl on 2026-11-27. The decisions it relies on are ADR-5 to ADR-8 in `.brain/decisions/`, all Accepted.

## 1. What Taskora is

Taskora is a multi-tenant Kanban application, in the spirit of Trello.

- A **platform administrator** (the Taskora operator) creates **clients**. A client is a tenant: a company or team using Taskora.
- The platform administrator invites a person from the client to be that client's **client administrator**.
- The client administrator invites the rest of their people as **members**.
- Inside a client, people create **boards**. A board has **swimlanes**, and each swimlane holds **cards**. Cards move between swimlanes and are reordered by drag and drop.
- Each client's data is invisible to every other client.

## 2. Where we are today

- Laravel 13, PHP 8.4, PostgreSQL 17 on the shared posbizcore server, with a dedicated `taskora` role (ADR-1).
- Email and password sign-in at `/`, with rate limiting (ADR-2). No registration and no password reset yet.
- Laravel Boost for AI-assisted development (ADR-3).
- The dashboard-ui theme and component kit, with a dashboard showing **sample data** (ADR-4).
- One table that matters: the default `users` table, with integer IDs and one seeded test user.
- Mail is set to the `log` mailer, so emails go to `storage/logs/laravel.log`.

## 3. Words we use

| Term | Meaning |
|---|---|
| Platform administrator | Runs Taskora itself. Creates and suspends clients and invites their first administrator. Not a member of any client by default. |
| Client | A tenant. Owns its boards, swimlanes and cards. Identified in URLs by a slug, for example `/acme/boards`. |
| Client administrator | A member of a client with the `Admin` role. Invites and removes members, and manages all of the client's boards. |
| Member | A member of a client with the `Member` role. Works on the client's boards. |
| Board | A Kanban board inside one client. |
| Swimlane | A column on a board ("To do", "Doing", "Done"), the same as a Trello list (Q1). |
| Card | One piece of work. Belongs to one swimlane at a time, at one position in it. |

## 4. Key decisions (all accepted)

| ADR | Decision proposed | Main alternative |
|---|---|---|
| ADR-5 | **One database with a `client_id` on every tenant table**, enforced by middleware, a model trait and policies. Clients appear in the URL as a slug: `/{client}/boards`. No tenancy package. | A database or schema per client (with a package such as `stancl/tenancy`) |
| ADR-6 | **Users are global and join clients through memberships** with a role (`Admin` or `Member`). Platform administrators are flagged on the user. **Invitations** are emailed, single-use, expire after 7 days, and are stored as a hash. UUIDv7 IDs, as in posbizcore. | One client per user, stored on the `users` table |
| ADR-7 | **Kanban data model**: `boards`, `swimlanes` and `cards`, each carrying `client_id`. Order is kept in an integer `position` with gaps of 1024, renumbered when a gap runs out. Archive instead of hard delete. | Fractional or string ordering keys (LexoRank) |
| ADR-8 | **Drag and drop with SortableJS** (one small MIT package, no framework), saving each move with a small JSON request, plus a "Move to" menu for keyboard users. | Livewire, or the browser's native drag and drop |

## 5. Data model (summary of ADR-5 to ADR-7)

All IDs are UUIDv7. Every table below except `users` carries `client_id`.

- `users`: `id`, `name`, `email` (unique), `password`, `is_platform_admin` (bool), `remember_token`, timestamps.
- `clients`: `id`, `name`, `slug` (unique), `suspended_at` (nullable), `created_by`, timestamps, soft deletes.
- `memberships`: `id`, `client_id`, `user_id`, `role` (`Admin` or `Member`), timestamps. Unique on `client_id` + `user_id`.
- `invitations`: `id`, `client_id`, `email`, `role`, `token_hash`, `invited_by`, `expires_at`, `accepted_at`, `revoked_at`, timestamps.
- `boards`: `id`, `client_id`, `name`, `description`, `created_by`, `archived_at`, timestamps.
- `swimlanes`: `id`, `client_id`, `board_id`, `name`, `position`, `archived_at`, timestamps. Indexed on `board_id` + `position`.
- `cards`: `id`, `client_id`, `board_id`, `swimlane_id`, `title`, `description`, `position`, `due_at`, `created_by`, `archived_at`, timestamps. Indexed on `swimlane_id` + `position`.

## 6. Routes and screens

| URL | Who | What |
|---|---|---|
| `/` | Guests | Sign in (exists) |
| `/invitations/{token}` | Anyone with the link | Accept an invitation: set a name and password, or sign in if the email already has an account |
| `/dashboard` | Signed in | From Phase 2: lists the clients you belong to (the client switcher) and goes straight to the client if there is only one. Platform administrators see the admin area link |
| `/admin/clients` | Platform admin | List, create, suspend clients; invite or re-invite a client's administrator |
| `/{client}/boards` | Client members | Board list; create a board |
| `/{client}/boards/{board}` | Client members | The Kanban board: swimlanes and cards, drag and drop |
| `/{client}/members` | Client admin | Members and pending invitations; invite, change role, remove |

## 7. Phases

Each phase ends with feature tests passing, Pint clean, a release note, and a working screen. A phase starts only after its ADRs are accepted.

### Phase 0: Foundations
Status: done on 2026-11-27 (branch `feature/phase-0-foundations`, see REL-8).

- Accept ADR-5 to ADR-8.
- Change the default `users` migration to UUIDv7 and add `is_platform_admin`. Nothing outside development uses the database yet, so we edit the migration and run `migrate:fresh`.
- `php artisan taskora:create-platform-admin` creates the first platform administrator from the console. Update the seeder.
- Add a Mailpit container to `docker-compose.yml` for development mail, with its web UI on host port 8026 (Q4).
- Keep the sample dashboard until Phase 2, when it becomes the "your clients" page.

### Phase 1: Clients (platform administrator)
Status: done on 2026-11-27 (branch `feature/phase-1-clients`, see REL-9). Suspension is recorded now; blocking a suspended client's members is enforced by the tenant middleware in Phase 2, because members don't exist until then.

- `clients` table, `Client` model, factory and policy.
- Admin screens: list, create (name and slug), edit, suspend and restore.
- A suspended client's members can't open any of its pages.
- Tests: only platform admins reach `/admin/*`; slug is unique (including deleted clients) and not a reserved path; suspend and restore.

### Phase 2: Invitations and memberships
Status: done on 2026-11-27 (branch `feature/phase-2-invitations`, see REL-10). Two changes from the outline: the `BelongsToClient` trait moves to Phase 3, where the first client-owned models (boards) appear; and the sample dashboard moved to each client's home page (`/{client}`) rather than being removed, until Phase 6 replaces it.

- `memberships` and `invitations` tables, `Role` enum (`Admin`, `Member`).
- The platform admin invites the client administrator by email. Client administrators invite members.
- Accepting creates the user, or attaches an existing user, as a member with the invited role. The link works once, expires after 7 days, and can be revoked or resent.
- Client admins can change roles and remove members. A client must always keep at least one administrator.
- Tenant resolution: the `{client}` route segment, checked by middleware that requires an active membership (or a platform admin). Every tenant model uses a `BelongsToClient` trait with a global scope.
- Tests: an invitation can't be reused, used after expiry, or used for a different email; a member of client A gets 404 on every client B URL; the last administrator can't be removed or demoted.

### Phase 3: Boards
Status: done on 2026-11-27 (branch `feature/phase-3-boards`, see REL-11). Any member can rename a board; archiving and restoring is for the creator (while still a member), client administrators and platform administrators.

- Add the `BelongsToClient` trait (global scope to the current client, `client_id` set on create) and use it on `Board`, then on `Swimlane` and `Card` in Phase 4.
- `boards` table, model, factory and policy. Create, rename, archive and restore.
- Board list at `/{client}/boards`.
- Tests: tenant isolation on every board route; members can create boards; only admins (or the board's creator) can archive.

### Phase 4: Swimlanes and cards
Status: done on 2026-11-27 (branch `feature/phase-4-swimlanes-cards`, see REL-12). Two changes from the outline: the card move endpoint (JSON for drag and drop, redirect for forms) and the "Move to" menu were built here, so Phase 5 only adds SortableJS on top; and the due date column is `due_on` (a date), not `due_at` as written in ADR-7, because cards have a due day, not a time.

- `swimlanes` and `cards` tables, models, factories and policies.
- A new board starts with three swimlanes: "To do", "Doing" and "Done".
- Add, rename, reorder and archive swimlanes. Add cards, edit title, description and due date, and archive cards.
- Card detail opens in a side panel or modal.
- Tests: positions stay ordered; a card can't move to a swimlane on another board or in another client.

### Phase 5: Drag and drop
Status: done on 2026-11-27 (branch `feature/phase-5-drag-and-drop`, see REL-13). Checked in a real browser with Playwright (KN-8).

Note: the move endpoints and the "Move to" menu already exist (Phase 4). Card moves are `PATCH /{client}/boards/{board}/cards/{card}/move` and swimlane moves are `PATCH /{client}/boards/{board}/swimlanes/{swimlane}/move`; both answer JSON when asked. Phase 5 adds SortableJS and a CSRF meta tag for its requests.

- Add SortableJS (ADR-8). Drag cards within and between swimlanes, and drag swimlanes to reorder them.
- Each drop sends `PATCH /{client}/cards/{card}/move` with the target swimlane and the neighbouring card IDs. The server computes the new position in a transaction and renumbers when needed.
- The "Move to" menu does the same without a mouse.
- Tests: move endpoint validation, renumbering, and isolation. Click through in a real browser before release.

### Phase 6: Real dashboard
Status: done on 2026-11-27 (branch `feature/phase-6-real-dashboard`, see REL-14). Cards have no assignees and moves aren't logged yet, so "my cards due soon" became cards due soon across the client plus an "Added by me" tab, and "recently moved" became "recently updated" (a move or edit updates the card). Assignees and an activity log in the Later list would make the original wording possible.

- Replace the dashboard cards with real data: my cards due soon, recently moved cards, board counts.

### Later (not planned in detail)
Time zones per user or client (times show in UTC until then, and "overdue" uses the UTC date); card assignees (then a true "my cards" view), labels, checklists, comments and attachments; board-level permissions (private boards); live updates for other people viewing the same board (Laravel Reverb); activity log (then "recently moved" on the dashboard); search; password reset; two-factor sign-in; client self-sign-up and billing.

## 8. Security rules that apply throughout

- Every tenant route resolves the client from the URL and checks membership. Models resolved from the URL must belong to that client, or the response is 404, never 403, so other clients' IDs are not confirmed.
- Every tenant table has `client_id` and every tenant query is scoped. Global scopes are a safety net; policies still check every action.
- Every endpoint gets an isolation test: a member of another client gets 404.
- Invitation tokens are random (at least 32 bytes), stored only as a SHA-256 hash, single-use, and expire after 7 days. Accepting is rate-limited.
- No secrets or customer data in `.brain/`, logs or tests.

## 9. Questions

Answered by Charl on 2026-11-27: Q1, Q2 and Q4. Q3 and Q5 follow the plan's defaults until someone asks otherwise.


- **Q1. Swimlanes or columns?** Answered: columns, like Trello lists. Cards move left and right between swimlanes. True swimlanes (rows and columns) are out of scope.
- **Q2. Can one person belong to more than one client?** Answered: yes, with a role in each (ADR-6). The UI needs a client switcher.
- **Q3. Board visibility.** The plan lets every member of a client see every board in it. Private boards come later.
- **Q4. Development mail.** Answered: a Mailpit container in Taskora's `docker-compose.yml`, web UI on port 8026.
- **Q5. Client URLs.** The plan puts the client slug in the path (`/acme/boards`). Subdomains (`acme.taskora.app`) are possible later but need wildcard DNS and TLS.
