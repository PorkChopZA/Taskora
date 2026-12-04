# Knowledge: The browser check couldn't sign in after the landing page moved sign-in to /login, and fell behind the app

- Date/time: 2026-12-04 09:13 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Validation status: Tested

## Context
While adding two-factor sign-in (ADR-37), `tests/Browser/run.sh` was run to check signing in through the code challenge in a real browser.

## Finding
`tests/Browser/drag_and_drop.py` opened `BASE_URL + "/"` and filled `#email`. Since the landing page (ADR-35, commit 6989ded) became the front page, `/` has no sign-in form, so the script timed out waiting for `#email` before any check ran. The script was last changed before that commit (c9fcbe8), so the browser check has not run since then, and card drawer changes made since then (attachments, board settings tabs, filters) were not checked in a browser.

After the script was changed to open `/login`, sign-in (including the two-factor challenge) and the next 29 checks passed. Three more checks then failed, because the app had changed while the check couldn't run:
- "the calendar shows my card on its due date": the Calendar needs the Standard plan or above (ADR-33, commit 633f71a). The fixture client had no subscription, so it was on Free, and `/calendar` showed the plan-required page.
- "an administrator creates checklist templates" was followed by a timeout on `#new-label-name`. Board settings moved into tabs (REL-53), so the Labels field sits on a tab that is closed until it is opened.
- "the card drawer has Edit, Comments, Checklist and Logs tabs": card attachments (ADR-36) added a Files tab.

## Resolution or guidance
- The script opens `/login`, opens board settings at `/edit#labels` (the page opens the tab named in the address), and expects the Files tab.
- `i2wt:browser-fixture create` puts the fixture client on the Team plan, set by hand (`Subscriptions::setManually`), so plan-gated pages open. Deleting the client removes the subscription with it.
- After these changes, all 67 checks passed (`tests/Browser/run.sh`, exit 0, 2026-12-04).
- Run `tests/Browser/run.sh` after changing the board, the card drawer or the plans, so the script doesn't fall behind again.

## Applicability and limitations
Applies to `tests/Browser/drag_and_drop.py` only. Feature tests were not affected.

## References
- `tests/Browser/drag_and_drop.py` (sign-in at the top of the `with sync_playwright()` block, calendar step after the archived cards checks)
- `tests/Browser/run.sh`
- `app/Console/Commands/BrowserFixture.php`, `tests/Feature/BrowserFixtureTest.php`
- `app/Http/Controllers/Client/CalendarController.php` (plan check)
- ADR-33, ADR-35, ADR-36, ADR-37, REL-53
