# ADR: Two-factor sign-in with authenticator-app codes, required for administrators

- Created: 2026-12-04 09:00 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted (partly superseded by ADR-40: users who must have 2FA may now clear it and set it up again)
- Supersedes: None

## Context
Charl asked for:
- every user to be able to switch on two-factor authentication (2FA) for their own account;
- a client administrator to be able to require 2FA for everyone in their client;
- a client administrator to be able to remove a user's 2FA, after which the user must set it up again at their next sign-in if the client requires it;
- client administrators and platform administrators to always have 2FA on.

What is already in place:
- Sign-in is hand-built with Blade (ADR-2): `AuthenticatedSessionController` and `LoginRequest`, rate-limited to 5 a minute per email and IP. ADR-2 and ADR-9 both left two-factor sign-in for its own decision, and noted Fortify as the alternative.
- Users are global and belong to clients through `memberships` with a `Role` (`Admin`, `Member`); platform administrators have `users.is_platform_admin` (ADR-6). One person can be in several clients.
- Client administrators manage members on `/{client}/members` (gate `manage-members`).
- Boost guidelines (CLAUDE.md, "Application Structure & Architecture") say not to add dependencies without approval.
- The PHP container has no GD (KN-23), so any QR code has to be drawn as SVG.

## Options considered
1. **Hand-built 2FA in the style of ADR-2, using `pragmarx/google2fa` for the codes and `bacon/bacon-qr-code` for an SVG QR code.**
   - Advantages: fits the existing sign-in; two small, widely used packages (the same two Fortify uses); time-based codes (TOTP, RFC 6238) work with any authenticator app (Google Authenticator, Microsoft Authenticator, 1Password, Authy).
   - Disadvantages: two new dependencies; the challenge page, recovery codes and enforcement have to be written and tested here.
2. **Laravel Fortify's two-factor feature.**
   - Advantages: ready-made and maintained by Laravel.
   - Disadvantages: Fortify wants to own the sign-in routes and pipeline; using only its 2FA beside the hand-built sign-in means fighting its login pipeline. Enforcement by client still has to be written. ADR-2 and ADR-9 chose not to use it.
3. **No new packages: write the TOTP check ourselves and show the setup key as text (no QR code).**
   - Advantages: no dependencies; TOTP is about 30 lines of `hash_hmac`.
   - Disadvantages: typing a 32-character key into a phone is error-prone; security code we maintain ourselves.
4. **Emailed one-time codes instead of an authenticator app.**
   - Advantages: nothing to install for users.
   - Disadvantages: weaker (a stolen mailbox, which is how passwords get reset anyway, gives both factors); depends on mail delivery at every sign-in.

## Decision
Option 1.

**Storage**
- `users`: `two_factor_secret` (encrypted cast), `two_factor_recovery_codes` (encrypted cast, a list of SHA-256 hashes), `two_factor_confirmed_at` (2FA is on only when this is set), `two_factor_last_used_step` (the last accepted 30-second time step, so a code can't be used twice).
- `clients`: `requires_two_factor` (bool, default false).

**Switching it on (Account page)**
- Account gets a "Two-factor authentication" section. Switching on generates a secret and shows a QR code and the key as text; it is on only after the user types a valid code from the app (confirmation). Asking for the password again is required to start setup, to disable, or to see new recovery codes.
- On confirmation the user gets 8 single-use recovery codes, shown once, with a button to make new ones.
- A user may switch 2FA off only when nothing requires it for them.

**Who must have it** (`User::mustUseTwoFactor()`)
- Platform administrators.
- Anyone who is an `Admin` in any client.
- Anyone who is a member of a client with `requires_two_factor` on.

**Enforcement**
- New middleware `EnsureTwoFactorIsEnabled` on every signed-in route. A user who must have 2FA and hasn't confirmed it is sent to the setup page, and can reach only setup, recovery codes and sign-out until it is done. This also covers someone made an administrator, or whose client switched the requirement on, while already signed in.

**Sign-in**
- After a correct password, a user with 2FA on is not signed in yet: their ID and the "remember me" choice are kept in the session and they go to `/two-factor-challenge`, which takes a 6-digit code or a recovery code. Only then does `Auth::login` run and the session regenerate. The pending sign-in expires after 5 minutes. The challenge is rate-limited to 5 tries a minute per pending user and IP.
- A used recovery code is removed. A password reset (ADR-9) does not switch 2FA off.

**Client administrators**
- The Members page gets a "Require two-factor authentication for everyone" setting, and shows each member's 2FA status.
- "Reset two-factor" on a member removes their secret, recovery codes and confirmation, signs them out of their other sessions, writes it to the log, and emails them that it happened. At their next sign-in they must set it up again if they must have it.
- A client administrator may reset 2FA only for a member of their own client who belongs to no other client and is not a platform administrator, and not for themselves. Otherwise, a client's admin could weaken another client's account. Platform administrators can reset anyone's, from the admin client page.

**Tests**: feature tests for setup and confirmation, wrong codes, the challenge (code, recovery code, replay, expiry, rate limit, remember me), enforcement for each kind of user, the client setting, resetting (allowed and refused cases), and disabling.

## Consequences
Accounts with the most power get a second factor, and clients can raise the bar for everyone. Existing client and platform administrators will be sent to set up 2FA the next time they open any page after deploy, so they need their phone handy. Someone who loses both their phone and recovery codes needs a client or platform administrator to reset it. Two packages are added. Sign-in tests and the browser check (ADR-14) need a user with 2FA off, or must pass the challenge.

## Approval and evidence
Approved by Charl on 2026-12-04 (Claude Code session, answers "Approve ADR-37" and "Own-client only").
Implemented in commit ed0e187 (branch feature/two-factor-sign-in, see REL-59). Tests: tests/Feature/TwoFactorChallengeTest.php, tests/Feature/TwoFactorControllerTest.php, tests/Feature/EnsureTwoFactorIsEnabledTest.php, tests/Feature/Client/MemberTwoFactorControllerTest.php, tests/Feature/BrowserFixtureTest.php; real-browser sign-in through the challenge with tests/Browser/run.sh.
Implementation note: platform administrators reset a member's two-factor from that client's Members page, which they can open for every client, rather than from a separate button on the admin client page. Most feature tests switch the enforcement middleware off (`Tests\TestCase::$enforcesTwoFactor`); EnsureTwoFactorIsEnabledTest switches it on.
