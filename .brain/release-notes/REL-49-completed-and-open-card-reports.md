# Release note draft: Completed cards and Open cards reports

- Created: 2026-12-03 09:00 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor
- Related PR/issue:
- Commit: 7530a08 (branch feature/card-reports)

Minor: a new feature; existing behaviour keeps working.

## User-visible change
- Inside a client, the sidebar's **Reports** item (until now a dimmed, planned item) opens the Reports page. It shows only for people who may open at least one report.
- **Completed cards**: cards in their board's Done swimlane (ADR-29), including cards archived after they were done. It shows the Card ID, title and board, who the card is assigned to, when it was created, when it was completed (entered Done), and how long it was open. Filters: board, and a completed date range (the last 30 days by default). Newest first.
- **Open cards**: active cards in active swimlanes that are not their board's Done swimlane. It shows the Card ID, who the card is assigned to, when it was created, its current swimlane, when it entered that swimlane, and how long it was open (from created to entering that swimlane). Filters: board, and then a swimlane of that board. The cards that have been longest in their swimlane come first.
- Each report has a **Download CSV** of the same filtered rows. Times are in the viewer's time zone, which the headings name.
- Client and platform administrators open both reports. On the **Members** page, each member has a tick box per report that client administrators can turn on. Members see only cards on boards they have access to (ADR-30).

## Security/compatibility impact
- Permissions: new gate `view-report` (client and platform administrators, and members listed for that report). New routes `client.reports.index`, `client.reports.show`, `client.reports.download`, and `client.members.reports.update` (behind `manage-members`). Leaving a client also ends the person's report access. CSV cells that start with `=`, `+`, `-` or `@` get a leading quote, so spreadsheets don't run them as formulas.
- Migrations: new column `cards.swimlane_entered_at`, backfilled from each card's latest move in the activity log, or from its created time if it never moved. New table `report_viewers`. Run `php artisan migrate --force` on deploy.
- Configuration (build or deploy steps): rebuild the front-end assets (part of the image build).
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed on branch feature/card-reports and fast-forwarded into main on 2026-12-03 (main at 09d3774). Not deployed yet. Full suite passed locally: 695 tests. The new tests are `tests/Feature/Client/ReportControllerTest.php`, `tests/Feature/Client/ReportViewerControllerTest.php` and `tests/Feature/CardSwimlaneEnteredAtMigrationTest.php`, plus new cases in `tests/Feature/Client/CardMoveControllerTest.php`, `tests/Feature/Client/HomeControllerTest.php` and `tests/Feature/SetCurrentClientTest.php`. On 2026-12-03 the pages were checked in Chromium (Playwright, desktop and phone widths) against throwaway `i2wt:browser-fixture` data. The Reports list, both reports, the Members page tick boxes and the CSV download worked, with no page errors. The data was deleted afterwards.

## Customer release note (draft)
**New: reports on completed and open work**
Administrators can now open **Reports** to see which cards were completed and how long they took, and which cards are still open and where they are. Both reports can be filtered by board and downloaded as a spreadsheet. Administrators can give individual team members access to each report on the Members page.
