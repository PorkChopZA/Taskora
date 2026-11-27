# Release note draft: Password reset, your account and local times (Phase 7)

- Created: 2026-11-27 20:39 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor (new features)
- Related PR/issue:
- Commit: 73be504 (branch feature/phase-7-accounts)

## User-visible change
- **Forgot your password?** on the sign-in page emails a link to choose a new password. The link works once, for 60 minutes. The page gives the same answer for every email, so it never reveals who has an account. A reset signs you in and signs you out everywhere else.
- **Your account**: click your name at the bottom of the sidebar to change your name, your time zone, or your password (your current password is needed; your other devices are signed out).
- **Local times**: dates and times show in your own time zone (everyone starts on Africa/Johannesburg). "Overdue" and "due this week" follow your own date, so a card due today no longer turns overdue at 02:00 South African time. The "UTC" labels are gone.

## Security/compatibility impact
- Permissions: reset and forgot-password pages are for signed-out visitors; the Account page is for the signed-in user only. Email and platform-administrator status can't be changed there.
- Migrations: `2026_11_27_183408_add_timezone_to_users_table` adds `users.timezone` (default `Africa/Johannesburg`). Run `php artisan migrate`. Run on the local `taskora_dev` on 2026-11-27; existing users got the default.
- Configuration (build or deploy steps): rebuild front-end assets. Reset emails need working mail (Mailpit in development).
- Browser storage: none new. Resets and password changes rotate the remember-me token and end other sessions.
- API clients or integrations: none.

## Validation
Committed on branch `feature/phase-7-accounts` (from `main`). Not pushed, merged or deployed.
`php artisan test`: 278 passed (801 assertions), 31 of them new: reset link sent, same answer for unknown emails and repeat requests, rate limits, single-use and expired links, wrong-email links, account updates and validation, password change rules, overdue on both sides of midnight in different time zones, times shown in the user's zone, and the browser fixture command (including refusing to run in production). Pint passed.
`tests/Browser/run.sh` (ADR-14): all 13 checks passed in Chromium against throwaway data, which was deleted afterwards.
Against the running app with a throwaway fixture user (deleted afterwards): the reset email arrived in Mailpit ("Reset your password"), its link changed the password and signed the user in; the account page saved Asia/Tokyo and showed the local time; changing the password needed the current one and showed the confirmation. Charl's own accounts were not touched.
Not reviewed in a PR.
Update 2026-11-27 21:01 Africa/Johannesburg: merged into `main` by fast-forward to 9912bc7 and pushed to GitHub, at Charl's request. No pull request or review. The full suite passed (367 tests) on that commit before the merge.

## Customer release note (draft)
**Reset your password, and see your own time**

Forgot your password? Use the link on the sign-in page to choose a new one. Click your name in the menu to update your details, change your password or pick your time zone; dates and "overdue" now follow your local time.
