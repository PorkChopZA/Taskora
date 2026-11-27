# ADR: Global users, client memberships with roles, and email invitations

- Created: 2026-11-27 19:27 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: None

## Context
A platform administrator creates clients and invites a person from each client to be its administrator. That administrator invites the client's other people (`docs/plan-v0.1-multi-tenant-kanban.md`). Today Taskora has the default `users` table (integer IDs) and email and password sign-in (ADR-2). posbizcore uses UUIDv7 user IDs, a `Role` enum, and abilities checked through Gates and policies (posbizcore ADR-5).

## Options considered
1. **Global users with a `memberships` table (`client_id`, `user_id`, `role`).** One person can belong to several clients, with a different role in each.
   - Advantages: matches Trello workspaces; consultants and agencies can work for several clients with one sign-in; roles are per client.
   - Disadvantages: a client switcher is needed; every check asks "which client?".
2. **One client per user, with `client_id` and `role` on `users`.**
   - Advantages: simplest; no switcher.
   - Disadvantages: the same email can't join two clients, so people need separate accounts; hard to change later.

For invitations:
A. **Store an invitation row with a hashed, single-use, expiring token, emailed as a link.**
B. **Create the user straight away with a random password and email a password-reset link.**
   - B needs password reset (not built, ADR-2) and creates accounts for people who never accept.

## Decision
Proposed: option 1 with invitations as in A.

- `users.id` and all new tables use UUIDv7 (`HasUuids`), as posbizcore does. The default migrations are edited before any shared environment exists.
- `users.is_platform_admin` (bool, default false) marks platform administrators. They are created only by `php artisan taskora:create-platform-admin`, never through the web.
- `memberships`: `client_id`, `user_id`, `role` (`App\Enums\Role`: `Admin`, `Member`), unique on the pair.
- Abilities are Gates and policies (`manage-clients`, `manage-members`, `view-board`, `update-card`, and so on). Views and routes check abilities, not role names.
- A client must always keep at least one `Admin`. Removing or demoting the last one is refused.
- Invitations: `client_id`, `email`, `role`, `token_hash` (SHA-256 of 32 random bytes), `invited_by`, `expires_at` (7 days), `accepted_at`, `revoked_at`. The plain token appears only in the emailed link.
- Accepting checks that the token is valid, not expired, not revoked, not already used, and that the client is active. A new email sets a name and password; an existing account signs in first, and the signed-in email must match the invitation. Accepting is rate-limited.
- Re-inviting an email revokes its earlier open invitation for that client.

## Consequences
Users can belong to several clients, and roles can be changed per client. Invitations don't need password reset to work. The UI needs a client switcher, and every authorisation check carries the client. Changing the `users` ID type means a `migrate:fresh` in development.

## Approval and evidence
Approved by Charl on 2026-11-27 (Claude Code session, answer "Approve all four").
Implemented in: not yet (see the phases in `docs/plan-v0.1-multi-tenant-kanban.md`).
