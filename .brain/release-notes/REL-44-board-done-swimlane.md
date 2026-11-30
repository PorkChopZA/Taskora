# Release note draft: Boards choose a Done swimlane, and done cards leave the personal views

- Created: 2026-11-30 21:24 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor
- Related PR/issue: ADR-29
- Commit: be8f1a9 (branch main)

## User-visible change
- Board settings (Board details) has a **Done swimlane** select: None, or one of the board's active swimlanes (an archived one that is already chosen stays listed as "(archived)").
- Cards in a board's Done swimlane no longer show on the Overview (Assigned to me, Overdue, Due soon, Added by me, Recently moved, the totals and the boards' card counts), My tasks or the Calendar. Moving a card out of Done brings it back.
- The Boards list's number counts cards not in the Done swimlane ("3 cards not in Done"); a board with no Done swimlane counts all its active cards ("N cards on the board"). It used to count cards not in the last swimlane.
- New boards use their Done swimlane automatically. Existing boards get their one active swimlane named "Done".
- Unchanged: the board, the card page and drawer, the Incoming cards chart, emails and the activity log.

## Security/compatibility impact
- Permissions: only people who can change board settings (BoardPolicy::update, ADR-17) choose the Done swimlane; it must be one of the board's own swimlanes.
- Migrations: `2026_11_30_192021_add_done_swimlane_id_to_boards_table` adds `boards.done_swimlane_id` (nullable foreign key to `swimlanes`, null on delete) and fills it for existing boards. It only adds data, so no backup is needed first.
- Configuration (build or deploy steps): rebuild the images and run migrations.
- Browser storage: none.
- API clients or integrations: none.

## Validation
Full suite passed locally (593 tests). New or changed tests: `tests/Feature/Client/BoardControllerTest.php` (choosing the Done swimlane or None, another board's swimlane refused, new boards use Done, the Boards list count), `HomeControllerTest.php`, `MyTasksControllerTest.php`, `CalendarControllerTest.php` (done cards left out) and `tests/Feature/BoardDoneSwimlaneMigrationTest.php` (the backfill; see KN-19). The migration ran on the local MySQL database and set all 3 boards. The settings page was not checked in a browser.

## Customer release note (draft)
Choose a Done swimlane in your board settings: finished cards then drop off your Overview, My tasks and Calendar.
