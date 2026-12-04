# Release note draft: Browser check brought up to date

- Created: 2026-12-04 09:29 Africa/Johannesburg
- Version/build: unversioned
- Release type: Patch (test tooling only)
- Related PR/issue:
- Commit: 773c691 (branch fix/browser-check-catch-up)

## User-visible change
No user-visible change.

The real-browser check (`tests/Browser/run.sh`) runs to the end again. The fixture client is on the Team plan, set by hand, so the Calendar opens. The script opens board settings on the Labels tab (`/edit#labels`) and expects the card drawer's Files tab. See KN-24 for why it had fallen behind.

## Security/compatibility impact
- Permissions: none.
- Migrations: none.
- Configuration (build or deploy steps): none. `i2wt:browser-fixture` still runs only in the local and testing environments.
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed on branch fix/browser-check-catch-up as 773c691 and fast-forwarded into main on 2026-12-04 (main at 9c4f9a8). Pushed to origin on 2026-12-04. `tests/Browser/run.sh` passed all 67 checks (exit 0), and the full feature suite passed with 855 tests, run as `www-data`. Both ran locally on 2026-12-04. Not deployed (nothing to deploy).

## Customer release note (draft)
None needed (internal change).
