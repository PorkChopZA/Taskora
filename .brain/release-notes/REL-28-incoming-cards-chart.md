# Release note draft: Incoming cards chart on the Overview

- Created: 2026-11-29 18:32 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor
- Related PR/issue:
- Commit: 6d349a6 (branch main)

## User-visible change
The Overview has a new chart of incoming cards above the other panels. Switch between 24 Hours (by the hour), 7 Days and 30 Days (by the day), between All cards and Assigned to me, and between all boards or one board. The total is shown on the left and the date range on the right; hovering the chart shows the count for each hour or day. "All cards" counts cards when they were created; "Assigned to me" counts cards when they were assigned to you. Cards archived since still count; cards on archived boards do not. Times follow your own time zone. The filters stay in the address, so a reload or a shared link shows the same chart. The chart is hidden until the client has a board.

## Security/compatibility impact
- Permissions: new route `GET /{client}/incoming-cards` (`client.incoming-cards`), open to members of the client like the Overview; added to the client isolation test.
- Migrations: none.
- Configuration (build or deploy steps): front-end must be rebuilt (`npm run build`).
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed to main as 6d349a6, not pushed or deployed. Full suite (`php artisan test`) passed, 538 tests, before the commit. New tests: `tests/Feature/Client/IncomingCardsControllerTest.php`. Checked by hand in Chromium (Playwright) at 1440px and 390px widths: filters swap the chart, the address keeps the filters, no horizontal scroll, no JavaScript errors. Design approved by Charl in ADR-24.

## Customer release note (draft)
**See how much new work is coming in**

The Overview now has a chart of incoming cards for the last 24 hours, 7 days or 30 days. Look at one board or all of them, and switch to "Assigned to me" to see when work was handed to you.
