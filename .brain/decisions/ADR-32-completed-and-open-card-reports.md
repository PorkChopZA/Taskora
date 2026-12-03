# ADR: Completed and open card reports, for client administrators and the members they choose

- Created: 2026-12-03 08:44 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: None

## Context
Charl asked for two reports for a client:

1. **Completed cards**: every card in its board's Done swimlane (ADR-29), with the Card ID, who it is assigned to, when it was created, when it was completed, and how long it was open (created to completed).
2. **Open cards**: every card not in Done, with the Card ID, who it is assigned to, when it was created, its current swimlane, when it entered that swimlane, and how long it has been open (created to entering the current swimlane).

Client administrators can see the reports, and they can give individual members of their team access too.

Rules that apply: abilities are gates and policies, not role names (ADR-6); every client-owned table carries `client_id` (ADR-5); every cross-board page shows only boards the person can see (ADR-30, "Consequences"); times are shown in the viewer's time zone (ADR-10). CLAUDE.md ("Application Structure & Architecture") forbids new dependencies without approval.

The problem with the data: the reports need to know **when a card entered its current swimlane**. Today this is only in the activity log (ADR-12), and `moved` entries store swimlane **names** (`from`, `to`), not ids (`app/Http/Controllers/Client/CardMoveController.php`). A renamed swimlane, or two swimlanes with the same name, makes the log unreliable for this. Matching JSON in the log is also slow and differs between MySQL and SQLite.

## Options considered
For "when the card entered its swimlane":

1. **New column `cards.swimlane_entered_at`**, set when the card is created and whenever it moves to another swimlane (not when it is reordered within a swimlane).
   - Advantages: exact and cheap to query and sort; does not depend on swimlane names; "completed at" is the same column for cards in Done.
   - Disadvantages: a migration and a backfill; for old cards the backfill is a best guess (see Decision).
2. **Work it out from the activity log** when the report is shown.
   - Advantages: no schema change.
   - Disadvantages: breaks when swimlanes are renamed or share a name; a correlated JSON query per card; harder to sort and filter.

For report access:

A. **A `can_view_reports` flag on `memberships`**, ticked by a client administrator on the Members page. It gives access to both reports.
   - Advantages: one switch per person; fits the Members page; small.
   - Disadvantages: access cannot be given to one report but not the other.
B. **A `report_viewers` table (membership, report key)**, one row per report per person.
   - Advantages: access per report.
   - Disadvantages: more to build and to manage for two reports.

## Decision
Options 1 and B.

- New nullable column `cards.swimlane_entered_at` (datetime). It is set to now when a card is created, and when `CardMoveController` moves it to another swimlane. Reordering within a swimlane does not change it. Archiving and restoring do not change it.
- Backfill in the migration: the time of the card's latest `moved` activity, otherwise the card's `created_at`. Every move to another swimlane has been logged since ADR-12, so the latest one is the move into the current swimlane, even if that swimlane was renamed since. Only moves made before the activity log existed are missing. New values are exact.
- New `App\Enums\Report` enum: `completed`, `open`.
- New `report_viewers` table: `client_id`, `user_id`, `report` (the enum), timestamps; primary key (`client_id`, `user_id`, `report`). Rows are deleted with the client or the user, and when the membership is deleted (`Membership::booted`, as for board access).
- The Members page gets a "Reports" column with one toggle per report for each member. Client administrators always have access to every report, so the toggles are not shown for them. Only `manage-members` can change them. A client administrator demoted to member keeps only the reports they are listed for.
- New gate `view-report` (Client, Report): platform administrators, the client's administrators, and members listed in `report_viewers` for that report.
- A member with report access sees only cards on boards they can see (ADR-30). Administrators see all boards.
- Pages: `GET /{client}/reports/completed` (`client.reports.completed`) and `GET /{client}/reports/open` (`client.reports.open`), linked from the client navigation for people with the gate. These are server-rendered Blade tables with the existing theme. No dependency is added.
- Both reports: active boards only. Cards on a board without a Done swimlane count as open. Assignees are listed by name, comma-separated, or "Unassigned". Dates use the viewer's time zone. Durations show as days and hours, for example "3 d 4 h".
- Completed report: cards in their board's Done swimlane, including archived ones, because they were completed. Completed = `swimlane_entered_at`. Filters: board, and a completed date range (default: the last 30 days). Newest first.
- Open report: active (not archived) cards not in Done. Duration = created to `swimlane_entered_at`, as asked. Filters: board and swimlane. Oldest entry into the swimlane first.
- Each report has a CSV download of the same filtered rows.
- Paginated, 50 rows per page.

## Consequences
Administrators can see throughput and stuck work without a new dependency. The card table gains one column that every move must keep up to date (tests guard this). Report access is per person and per report; a new report needs a new enum case and its own toggle. Durations for cards that moved before this release depend on the backfill.

## Approval and evidence
Approved by Charl on 2026-12-03 (Claude Code session, answers "Approve", "Per report", "Only their boards", and the extras "Board filter", "CSV download", "Include archived done cards").
Implemented in: commit 7530a08 (branch feature/card-reports, see REL-49). Tests: `tests/Feature/Client/ReportControllerTest.php`, `tests/Feature/Client/ReportViewerControllerTest.php`, `tests/Feature/CardSwimlaneEnteredAtMigrationTest.php`, and new cases in `tests/Feature/Client/CardMoveControllerTest.php` (full suite on that commit: 695 passed on 2026-12-03).
