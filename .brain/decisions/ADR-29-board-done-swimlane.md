# ADR: Each board chooses its Done swimlane, and done cards leave the personal views

- Created: 2026-11-30 21:18 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: None

## Context
Boards start with the swimlanes To do, Doing and Done (`Swimlane::DEFAULT_NAMES`), but nothing marks a swimlane as "done". The Boards list counts unfinished cards as those not in the board's **last** active swimlane. The Overview, My tasks and the Calendar show every active card on active boards and swimlanes, so finished cards keep appearing there (overdue, due soon, assigned to me).

Charl asked for board settings to let the user pick the Done swimlane, and for cards in it to stop showing on the Overview, My tasks and the Calendar.

## Options considered
1. **`boards.done_swimlane_id` (nullable, the board's own swimlane).**
   - Advantages: exactly one Done swimlane per board by construction; one place to read it; "no Done swimlane" is simply null.
   - Disadvantages: a foreign key from boards to swimlanes, while swimlanes already point at boards.
2. **`swimlanes.is_done` flag.**
   - Advantages: lives on the swimlane; no cross reference.
   - Disadvantages: needs extra code (or a partial unique index) to keep it to one per board; "which lane is done" means a query over the lanes.
3. **Keep using the last swimlane as Done; no setting.**
   - Advantages: no schema change.
   - Disadvantages: not what was asked; reordering lanes silently changes what counts as done.

## Decision
Option 1.

- New nullable column `boards.done_swimlane_id` (foreign key to `swimlanes`, set to null if the swimlane row is ever deleted).
- Board settings (Board details, board administrators, BoardPolicy::update) get a **Done swimlane** select: "None" plus the board's active swimlanes. The request only accepts a swimlane of the same board.
- New boards get their default Done swimlane chosen automatically.
- Existing boards: the migration picks the board's active swimlane named "Done" when there is exactly one; otherwise it is left as None. (Locally all 3 boards have one; the live database is not checked.)
- A card counts as done while it is in its board's Done swimlane. Done cards are left out of:
  - the Overview: Assigned to me, Overdue, Due soon, Added by me, Recently moved, the card and overdue totals, and the per-board card counts;
  - My tasks;
  - the Calendar (dated and undated).
- Not changed: the board itself (the Done swimlane and its cards show as now), the card's own page and drawer, search of archived cards, the Incoming cards chart (it counts cards when they arrive, which is history), emails and the activity log.
- The Boards list's unfinished count uses the Done swimlane (cards not in it). A board with no Done swimlane counts all its active cards. The chip's label names the Done swimlane.
- If the Done swimlane is archived, it stays selected; its cards are hidden anyway because archived swimlanes' cards are already left out.

## Consequences
Finished work drops out of personal lists as soon as a card is moved to Done, so overdue and due-soon lists show only open work. Moving a card out of Done brings it back. A board without a Done swimlane behaves as today in those views.

## Approval and evidence
Approved by Charl on 2026-11-30 (Claude Code session, answer "Approve as written").
Implemented in: commit be8f1a9 (branch main, see REL-44). Tests: `tests/Feature/Client/BoardControllerTest.php`, `tests/Feature/Client/HomeControllerTest.php`, `tests/Feature/Client/MyTasksControllerTest.php`, `tests/Feature/Client/CalendarControllerTest.php`, `tests/Feature/BoardDoneSwimlaneMigrationTest.php`.
