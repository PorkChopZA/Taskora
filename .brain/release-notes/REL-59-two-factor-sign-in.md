# Release note draft: Two-factor sign-in, required for administrators

- Created: 2026-12-04 09:17 Africa/Johannesburg
- Version/build: unversioned
- Release type: Major (new security capability that changes how administrators sign in: they must set it up before they can use any other page)
- Related PR/issue:
- Commit: ed0e187 (branch feature/two-factor-sign-in)

## User-visible change
- The Account page has a "Two-factor authentication" card that links to `/account/two-factor`. There a user enters their password, scans a QR code (or types the setup key) into an authenticator app, and enters a code to turn it on. They then see 8 single-use recovery codes, once. They can make new recovery codes, and turn 2FA off if nothing requires it. Both need their password.
- Signing in with 2FA on asks for a 6-digit code, or a recovery code, after the password. Each code works once. 5 wrong tries a minute are allowed, and the code step expires after 5 minutes. "Keep me signed in" still applies.
- A password reset no longer signs a user with 2FA straight in: it asks for the code first.
- Platform administrators, client administrators, and members of a client that requires 2FA must set it up. Until they do, every page sends them to the setup page; signing out still works.
- The client Members page has a "Require two-factor authentication for everyone" setting and shows "2FA on" or "2FA off" for each person. A "Reset 2FA" button clears a member's 2FA, signs them out everywhere and emails them. Client administrators can reset only members who belong to no other client and aren't platform administrators, and not themselves. Platform administrators can reset anyone except themselves.

## Security/compatibility impact
- Permissions: new gate `reset-two-factor`. The new Members page actions use `manage-members`.
- Migrations: `2026_12_04_070401_add_two_factor_columns` adds `users.two_factor_secret`, `two_factor_recovery_codes` (both encrypted with the app key), `two_factor_confirmed_at` and `two_factor_last_used_step`, plus `clients.requires_two_factor` (default false). It must be run on deploy.
- Configuration (build or deploy steps): new Composer packages `pragmarx/google2fa` and `bacon/bacon-qr-code`, installed by the image build. No new `.env` settings. Changing `APP_KEY` would make stored 2FA secrets unreadable. After deploy, every existing platform and client administrator must set up 2FA on their next page load, so they need their phone ready.
- Browser storage: none new. The pending sign-in waits in the server session.
- API clients or integrations: page scripts get a JSON 403 with a message if a user still has to set up 2FA. The slug `two-factor-challenge` is now reserved.

## Validation
Committed on branch feature/two-factor-sign-in as ed0e187 and fast-forwarded into main on 2026-12-04 (main at 63c26ca). Pushed to origin on 2026-12-04; not deployed yet. The full suite passed locally: 855 tests. New tests are in `tests/Feature/TwoFactorChallengeTest.php`, `tests/Feature/TwoFactorControllerTest.php`, `tests/Feature/EnsureTwoFactorIsEnabledTest.php` and `tests/Feature/Client/MemberTwoFactorControllerTest.php`. `tests/Browser/run.sh` signed in through the code challenge in Chromium and passed the board and drawer checks up to the calendar check. The calendar check failed for a reason not related to this change (KN-24). The new pages were not reviewed visually by a person. ADR-37 was approved by Charl on 2026-12-04.

## Customer release note (draft)
### Two-factor authentication
You can now protect your account with a code from an authenticator app on your phone, such as Google Authenticator or Microsoft Authenticator, as well as your password. Turn it on from your Account page, and keep your recovery codes somewhere safe in case you lose your phone.

Administrators now need two-factor authentication, and administrators can require it for everyone in their organisation from the Members page. If someone loses their phone, an administrator can reset it so they can set it up again.
