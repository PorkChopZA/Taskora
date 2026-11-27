# Release note draft: Drag and drop on boards (Phase 5)

- Created: 2026-11-27 20:08 Africa/Johannesburg
- Version/build: unversioned (sortablejs 1.15.7)
- Release type: Minor (new feature)
- Related PR/issue:
- Commit: bdaf580 (branch feature/phase-5-drag-and-drop)

## User-visible change
- Drag a card to reorder it in its swimlane or move it to another swimlane. Drag a swimlane by its name to reorder the board.
- Each move is saved straight away and the card counts update. If a move can't be saved, the card or swimlane goes back where it was and a red message explains why (for example "Your session has expired. Reload the page and try again.").
- On touch screens, press and hold briefly to start dragging, so scrolling the board still works.
- Clicking a card still opens it, and the **Move to** menu and swimlane menu still work for keyboard users. Archived boards can't be dragged.

## Security/compatibility impact
- Permissions: unchanged. Drags use the Phase 4 move endpoints, which check membership, board and swimlane, and CSRF.
- Migrations: none.
- Configuration (build or deploy steps): `npm install` now installs `sortablejs` (a runtime dependency, MIT licence), then rebuild front-end assets. The board script is a separate chunk (about 14 kB gzipped) loaded only on editable boards.
- Browser storage: none.
- API clients or integrations: none new.

## Validation
Committed on branch `feature/phase-5-drag-and-drop` (from `feature/phase-4-swimlanes-cards`). Not pushed, merged or deployed.
`php artisan test`: 241 passed (673 assertions), including the markup drag and drop relies on and its absence on archived boards. Pint passed.
Real-browser check with Playwright and Chromium against the running app, signed in as owner@acme.test on the "Sprint 12" board (KN-8): a dragged card was saved (HTTP 200) and stayed in its new swimlane after a reload, with the count badge updated; a dragged swimlane was saved and stayed first after a reload; with the move endpoint made to answer 422 and then 419, the card went back and the right message showed each time; a plain click still opened a card; no page errors. The runs left that board's swimlanes and cards in a different order in the local dev database.
Not reviewed in a PR.
Update 2026-11-27 20:15 Africa/Johannesburg: merged into `main` by fast-forward to 4753dda and pushed to GitHub, at Charl's request. No pull request or review. The full suite passed (247 tests) on that commit before the merge.

## Customer release note (draft)
**Drag and drop**

Move cards by dragging them between swimlanes, and reorder swimlanes by dragging their names. Changes save instantly. Prefer the keyboard? Open a card and use Move to.
