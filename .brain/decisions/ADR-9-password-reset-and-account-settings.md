# ADR: Password reset and account settings with Laravel's password broker

- Created: 2026-11-27 20:24 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: None

## Context
v0.2 plan (`docs/plan-v0.2-working-together.md`), Phase 7. Users sign in with email and password (ADR-2), but nobody can reset a forgotten password or change their own name or password. ADR-2 left password reset out of scope for its own decision. Mail goes through Mailpit in development (REL-8). The default `password_reset_tokens` table already exists. Boost guidelines say not to add dependencies without approval.

## Options considered
1. **Laravel's built-in password broker (`Password::sendResetLink`, `Password::reset`), with our own controllers and Blade views, in the same style as the sign-in (ADR-2).**
   - Advantages: no new package; tokens hashed, expiring and throttled by the framework; matches the existing hand-built sign-in.
   - Disadvantages: a few controllers and views to write and test.
2. **Laravel Fortify.**
   - Advantages: reset, profile updates and two-factor sign-in ready-made.
   - Disadvantages: a new package that would also take over the existing sign-in routes, or sit beside them; ADR-2 chose not to use it.

## Decision
Proposed: option 1.

- "Forgot your password?" on the sign-in page leads to a form that emails a reset link. The page always says "If that email has an account, we've sent a link", whether or not it does.
- Reset links expire after 60 minutes and work once (`config/auth.php` passwords settings). Requests are throttled (the broker's 60-second throttle, plus route throttling).
- A successful reset signs the user in, regenerates the session, and signs out their other sessions (`Auth::logoutOtherDevices` needs the password, so rotate the remember token and delete their other database sessions).
- **Account** page at `/account`: change name; change password (current password required, `Password::defaults()`); choose a time zone (ADR-10). Email changes are out of scope (they need verification).
- Tests cover the happy path, unknown email, expired and reused tokens, throttling, and account validation.

## Consequences
Users can look after their own accounts without a new dependency. Two-factor sign-in still needs its own decision later; if Fortify is chosen then, these flows could move to it.

## Approval and evidence
Approved by Charl on 2026-11-27 (Claude Code session, answer "Approve all six").
Implemented in: commit 73be504 (branch feature/phase-7-accounts, see REL-16).
