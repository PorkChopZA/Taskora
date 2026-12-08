# Release note draft: Users can clear their own two-factor sign-in

- Created: 2026-12-08 19:35 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor (new self-service option; existing 2FA keeps working)
- Related PR/issue:
- Commit: 1e2a434 (branch feature/clear-own-two-factor)

## User-visible change
On **Account → Two-factor authentication**, the "Turn off" box is now **"Change or clear"** and is shown to every user with two-factor authentication on, including administrators and members of organisations that require it. Clearing asks for the password and for a code from the authenticator app or a recovery code, and signs the user out on their other devices. Users who must have two-factor authentication get a new QR code straight away and can't use the rest of the app until they confirm their new app. Other users end with it off.

## Security/compatibility impact
- Permissions: users who must have 2FA can now clear it themselves (ADR-40, replacing that rule in ADR-37). Clearing needs the password and a second-factor code; a stolen session and password are not enough. Each clear is logged.
- Migrations: none.
- Configuration (build or deploy steps): none.
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed on branch feature/clear-own-two-factor as 1e2a434 and fast-forwarded into main on 2026-12-08 (main at caaf458). Pushed to origin on 2026-12-08. Full suite passed locally before the commit: 886 tests, including the new clear tests in `tests/Feature/TwoFactorControllerTest.php`. Not checked in a real browser. Not deployed yet.

## Customer release note (draft)
**Move two-factor sign-in to a new phone**
You can now clear two-factor authentication from your Account page using your password and a code from your app or a recovery code. If your organisation requires two-factor sign-in, you'll be guided straight into setting it up on your new phone.
