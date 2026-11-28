# Release note draft: Collapsible swimlanes, an archived cards drawer, and a cleaner drag

- Created: 2026-11-28 19:22 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor (new features that keep existing behaviour working, plus a style fix)
- Related PR/issue:
- Commit: 7d84aff (branch feature/board-administrators)

## User-visible change
- Dragging a card no longer shows a bullet dot or a dark square outline. The dragged card and the one it came from get a rounded purple outline.
- Double-click a swimlane's header to collapse it into a narrow strip with its name written vertically and its card count. Double-click the strip to open it again. A toggle button does the same from the keyboard. Each person's collapsed swimlanes are remembered per board in their own browser.
- Archived cards are no longer listed under the board. An **Archived cards** button at the top of the board (shown when there are any) opens a drawer that lists them with their swimlane and archive date, and a search box filters them by title. Clicking one opens it in the card drawer, where board administrators can restore it.
- After archiving a card, the message now says to find it under Archived cards at the top of the board.

## Security/compatibility impact
- Permissions: none changed. Collapsing is open to every member; restoring still needs a board administrator (ADR-17).
- Migrations: none.
- Configuration (build or deploy steps): rebuild front-end assets (`npm run build`).
- Browser storage: `localStorage` key `taskora:collapsed-swimlanes:<board id>` holds the IDs of the swimlanes a viewer collapsed. If storage is unavailable, collapsing still works until the page is reloaded.
- API clients or integrations: none. The board page accepts `?archived=1` (drawer open) and `?q=` (filter by title).

## Validation
Committed on branch feature/board-administrators, not merged. `php artisan test`: 455 passed, 4 failed; the 4 (`tests/Feature/SanitizedHtmlTest.php` three, `tests/Feature/ConvertCardDescriptionsMigrationTest.php` one) also fail on CB/Styling-uptdates without these changes. New feature tests in `tests/Feature/Client/CardControllerTest.php`. `tests/Browser/run.sh` passed every step, including new steps for the dragged copy, collapsing and the archived cards drawer, and its screenshots were checked. Requested by Charl in the Claude Code session. Not deployed.

## Customer release note (draft)
**Tidier boards**

You can now collapse a column by double-clicking its title, so the board shows only what you're working on. Taskora remembers which columns you collapsed on each board.

Archived cards have moved off the board into their own panel. Open it with the Archived cards button and search by title to find the card you need.

Update 2026-11-28 20:12 Africa/Johannesburg: merged into `main` by fast-forward to ac8d26f and pushed to GitHub, at Charl's request. No pull request or review. On that commit `php artisan test` had 513 passed and 4 failed (`tests/Feature/SanitizedHtmlTest.php` three, `tests/Feature/ConvertCardDescriptionsMigrationTest.php` one); those 4 came in with the earlier styling commit c4f0ad7 and were not fixed before the merge.
