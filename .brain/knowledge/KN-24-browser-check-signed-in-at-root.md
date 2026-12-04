# Knowledge: The browser check couldn't sign in after the landing page moved sign-in to /login

- Date/time: 2026-12-04 09:13 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Validation status: Tested

## Context
While adding two-factor sign-in (ADR-37), `tests/Browser/run.sh` was run to check signing in through the code challenge in a real browser.

## Finding
`tests/Browser/drag_and_drop.py` opened `BASE_URL + "/"` and filled `#email`. Since the landing page (ADR-35, commit 6989ded) became the front page, `/` has no sign-in form, so the script timed out waiting for `#email` before any check ran. The script was last changed before that commit (c9fcbe8), so the browser check has not run since then, and card drawer changes made since then (attachments, board settings tabs, filters) were not checked in a browser.

After the script was changed to open `/login`, sign-in (including the two-factor challenge) and the next 29 checks passed. The check "the calendar shows my card on its due date" then failed. That step assigns the card and sets a due date in the drawer, which ADR-37 doesn't change. Its cause has not been investigated.

## Resolution or guidance
The script now opens `/login`. Investigate the calendar step separately: start from the drawer's Assign and Save card buttons in `resources/views/client/boards/card-panel.blade.php`.

## Applicability and limitations
Applies to `tests/Browser/drag_and_drop.py` only. Feature tests were not affected.

## References
- `tests/Browser/drag_and_drop.py` (sign-in at the top of the `with sync_playwright()` block, calendar step after the archived cards checks)
- `tests/Browser/run.sh`
- ADR-35, ADR-37
