# Release note draft: Boards (Phase 3)

- Created: 2026-11-27 19:54 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor (new feature)
- Related PR/issue:
- Commit: 4ea6bdd (branch feature/phase-3-boards)

## User-visible change
Inside a client, the sidebar's **Boards** link now works.
- The Boards page lists the client's boards by name, with archived boards in their own section, and a form to create a board (name, optional description).
- Any member can create a board, open it, and rename it or change its description.
- The board's creator, the client's administrators and platform administrators can **archive** a board, and restore it from its page. Archived boards show a banner and stay readable.
- A board page shows its name and description. Swimlanes and cards come in the next phase; until then the page says so.

## Security/compatibility impact
- Permissions: board pages need membership of the client (404 otherwise, as for every client page). A board from another client in the URL gives 404. Archiving someone else's board without being a client administrator gives 403. A creator who has left the client can't archive (they no longer reach the client at all).
- Migrations: new `boards` table. Run `php artisan migrate`. Run on the local `taskora_dev` on 2026-11-27.
- Configuration (build or deploy steps): rebuild front-end assets.
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed on branch `feature/phase-3-boards` (from `feature/phase-2-invitations`). Not pushed, merged or deployed.
`php artisan test`: 172 passed (480 assertions), 38 of them new, including the BelongsToClient scope and the board routes in the tenant isolation test. Pint passed.
Against the running app: owner@acme.test created three boards in Acme Design (Website relaunch, Annual report, Hiring); aisha@acme.test (member) renamed Hiring to Hiring 2027 but got 403 archiving it; the owner archived and restored it; admin@example.com opened an Acme board; the member got 404 for an Acme board under `/karoo`. These boards remain in the local dev database. Screenshots of the list and an archived board matched the theme.
Implementation note: the current client is now bound in the container while a client page is handled, as ADR-5 describes (REL-10 noted it wasn't yet).
Not reviewed in a PR.
Update 2026-11-27 20:15 Africa/Johannesburg: merged into `main` by fast-forward to 4753dda and pushed to GitHub, at Charl's request. No pull request or review. The full suite passed (247 tests) on that commit before the merge.

## Customer release note (draft)
**Boards**

Create boards for your projects and teams from the new Boards page. Everyone in your organisation can see and rename boards; administrators and the person who created a board can archive it when it's no longer needed, and restore it later.
