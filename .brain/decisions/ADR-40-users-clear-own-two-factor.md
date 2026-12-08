# ADR: Users can clear their own two-factor sign-in and set it up again

- Created: 2026-12-08 19:32 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: ADR-37 (only its rule that a user may switch 2FA off only when nothing requires it)

## Context
Charl asked that a signed-in user be able to change their two-factor sign-in, by clearing it themselves.

What is in place (ADR-37):
- `/account/two-factor` lets a user set up 2FA, make new recovery codes, and turn it off, each after typing their password again.
- Turning it off is refused when `User::mustUseTwoFactor()` is true (platform administrators, client administrators, members of a client that requires it). Those users have no way to move to a new phone or authenticator app; only a client or platform administrator can reset it for them.
- `TwoFactor::remove()` clears the secret, recovery codes and confirmation, rotates the remember token and ends the user's other sessions.
- `EnsureTwoFactorIsEnabled` sends a user who must have 2FA and hasn't confirmed it to the setup page, and allows only setup and sign-out until it is done.
- docs/brain-setup.md, "Step 4": a change to a security control needs an ADR, and an accepted ADR is changed only by a new one.

## Options considered
1. **Clear with password only, for everyone.** Remove the "only when nothing requires it" rule. A user who must have 2FA is then put straight into setup with a new secret, and the middleware keeps them there until they confirm it.
   - Advantages: smallest change; same check (password) as today's "turn off".
   - Disadvantages: anyone holding an open session and the password can swap the second factor for their own, which is the case 2FA is meant to stop.
2. **Clear with password plus a current code from the app or an unused recovery code.** Otherwise as option 1.
   - Advantages: proves the user still has the second factor, so a stolen session and password is not enough to replace it. Someone who lost their phone but kept recovery codes can still do it themselves; someone with neither still goes to an administrator (ADR-37).
   - Disadvantages: one more field; a user with no phone and no recovery codes can't do it themselves.
3. **Replace without a gap:** set up the new app alongside the old one, and the old secret is swapped out only when the new one is confirmed.
   - Advantages: the account is never without a second factor.
   - Disadvantages: needs a pending-secret column and a second setup flow; more code and tests for little gain over option 2, since option 2 starts the new setup immediately.

## Decision
Option 2.
- The "Turn off" card on `/account/two-factor` becomes "Change or clear" for every user with 2FA on. It asks for the password and for a code from the app or a recovery code.
- Clearing uses `TwoFactor::remove()`, so other sessions end and the remember token is rotated, and writes it to the log.
- A user who doesn't have to have 2FA ends with it off and can set it up again when they choose.
- A user who must have 2FA is put straight into setup with a new secret (`TwoFactor::begin()`), and `EnsureTwoFactorIsEnabled` keeps them on the setup page until they confirm the new app.
- Wrong codes are refused, and the clear action is rate-limited like the challenge.

## Consequences
Users can move to a new phone or authenticator app without an administrator. Required users are briefly without a confirmed second factor between clearing and confirming, but the middleware lets them reach only setup and sign-out in that time. Users who lost both phone and recovery codes still need an administrator reset.

## Approval and evidence
Approved by Charl on 2026-12-08 (Claude Code session, answer "Password + 2FA code").
Implemented in commit 1e2a434 (branch feature/clear-own-two-factor, fast-forwarded into main, see REL-64). Tests: tests/Feature/TwoFactorControllerTest.php.
