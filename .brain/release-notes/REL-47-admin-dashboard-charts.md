# Release note draft: Platform-wide charts on the administrators' dashboard

- Created: 2026-12-02 22:42 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor
- Related PR/issue:
- Commit: d0047f5 (branch feature/board-access-and-admin-charts)

## User-visible change
- Platform administrators' dashboard ("Your clients") shows three charts above the client list. Nobody else sees them.
- **Incoming cards**: new cards across every customer, over the last 24 hours, 7 days or 30 days, in the viewer's time zone.
- **Activity**: every change in the card history (edits, moves, comments, assignments and so on) over the same period.
- Both share one set of filters: the time range, **All customers** or one customer, and **All boards** or one board (listed under its customer). Choosing a board under All customers names its customer. A filter change swaps both charts in place and the address bar keeps the filters.
- **Open cards per customer**: a bar chart with one column per customer, most first, counting cards that aren't archived, are on an active board and swimlane, and aren't in the board's Done swimlane. The filters above don't apply to it.
- In all three, deleted customers are left out and suspended ones count; the line charts leave out archived boards.

## Security/compatibility impact
- Permissions: new route `admin.incoming-cards` (`/admin/incoming-cards`), behind the existing `manage-clients` gate (platform administrators only).
- Migrations: none.
- Configuration (build or deploy steps): rebuild the front-end assets (part of the image build).
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed on branch feature/board-access-and-admin-charts (not merged or deployed). Full feature suite passed locally: 631 tests. New tests in `tests/Feature/Admin/IncomingCardsControllerTest.php` cover the filters, the totals of both line charts, the open-card counts and order, and that non-platform administrators neither see nor reach the charts. The new bar chart component was rendered on its own with sample data and screenshotted with Playwright (no page errors); the dashboard itself was not checked in a browser because that needs a platform administrator account.

## Customer release note (draft)
Internal only: these charts are for platform administrators, not customers.
