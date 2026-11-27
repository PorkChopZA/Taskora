# Release note draft: Swimlanes and cards (Phase 4)

- Created: 2026-11-27 20:03 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor (new feature: the Kanban board itself)
- Related PR/issue:
- Commit: f9569ce (branch feature/phase-4-swimlanes-cards)

## User-visible change
Boards are now real Kanban boards.
- A new board starts with three swimlanes: **To do**, **Doing** and **Done**. Boards created before this change start empty and can have swimlanes added.
- Each swimlane is a column with its cards from top to bottom and a card count. Its menu (⋮) renames it, moves it left or right, or archives it. A dashed column at the end adds a swimlane.
- Type in **Add a card** at the bottom of a swimlane to add a card at the bottom.
- Click a card to open it in a panel over the board (it has its own web address). There you change the title, description and due date, **Move to** another swimlane at the top or bottom, or archive the card. Escape or × closes the panel.
- Cards show their due date; overdue dates show in red.
- Archived swimlanes and cards are listed below the board and can be restored. An archived board is read-only until it's restored.
- Drag and drop is not here yet; it comes in the next phase.

## Security/compatibility impact
- Permissions: every member of the client can change any board's swimlanes and cards (plan Q3). Nobody can change an archived board's contents. Swimlanes and cards from another board or client in a URL give 404, and moving a card to another board's swimlane is refused.
- Migrations: new `swimlanes` and `cards` tables. Run `php artisan migrate`. Run on the local `taskora_dev` on 2026-11-27.
- Configuration (build or deploy steps): rebuild front-end assets (new board styles and the Escape-to-close script).
- Browser storage: none.
- API clients or integrations: the move endpoints answer JSON when the request accepts JSON; drag and drop will use them in Phase 5. Not a public API.

## Validation
Committed on branch `feature/phase-4-swimlanes-cards` (from `feature/phase-3-boards`). Not pushed, merged or deployed.
`php artisan test`: 239 passed (659 assertions), 61 of them new, including ordering, renumbering, moves between swimlanes, refused moves to another board or client, archived boards being read-only, and the new routes in the tenant isolation test. Pint passed.
The tests run on SQLite, which ignores row locks, so ordering was also checked on PostgreSQL against the running app: as owner@acme.test, created board "Sprint 12" (got To do, Doing, Done), added four cards, used Move to (top of Doing, bottom of Done), then made twelve JSON moves into the same slot until the gap ran out. Move 11 renumbered the swimlane, and the final order and positions were correct (1024, 1280, 1536, 3072). No errors were logged. This board remains in the local dev database. Screenshots of the board and an open card matched the theme.
Due date column is `due_on` (date), where ADR-7 says `due_at`; recorded in the plan.
Not reviewed in a PR.
Update 2026-11-27 20:15 Africa/Johannesburg: merged into `main` by fast-forward to 4753dda and pushed to GitHub, at Charl's request. No pull request or review. The full suite passed (247 tests) on that commit before the merge.

## Customer release note (draft)
**Your boards come to life**

Boards now have swimlanes and cards. New boards start with To do, Doing and Done. Add cards, open them to write details and set a due date, and move them between swimlanes as work progresses. Add, rename and reorder swimlanes to fit how your team works. Overdue cards stand out in red.
