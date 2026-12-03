# ADR: Session login built with Blade, shown at the root URL

- Created: 2026-11-27 18:57 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted (sign-in at `/` superseded by ADR-35)
- Supersedes: None

## Context
Charl asked for `/` to show a login screen. Taskora is a stock Laravel 13 skeleton. It has the default `users` table and `User` model, the `web` session guard (`config/auth.php`), Tailwind v4 through Vite, and one view (`welcome.blade.php`). There is no authentication, layout or component yet. This is Taskora's first authentication decision, so it sets the pattern for everything that follows.

The sister repo posbizcore built its admin login by hand (its ADR-5): an `AuthenticatedSessionController`, a `LoginRequest` form request with rate limiting, and Blade views. It added no new packages.

## Options considered
1. **Hand-built session login: a controller, a form request and Blade views, with no new packages.**
   - Advantages: no dependencies; small and easy to read; the same structure as posbizcore; easy to test with feature tests.
   - Disadvantages: password reset, email verification and two-factor login would each have to be written later.
2. **Laravel Fortify for the login logic, with our own Blade views.**
   - Advantages: login, password reset, email verification and two-factor login come ready-made and maintained by Laravel.
   - Disadvantages: adds a package and its config, routes and actions, most of which are unused for now; differs from posbizcore.
3. **A Laravel starter kit (Livewire, React or Vue).**
   - Advantages: a complete, styled auth UI and settings pages.
   - Disadvantages: starter kits are meant for new projects, and adding one later overwrites files. It also commits Taskora to a front-end stack before anyone has decided on one.

## Decision
Proposed: option 1.

- `GET /` shows the login form to guests, at the route named `login`. Signed-in users are redirected to `/dashboard`.
- `POST /login` checks email and password with `Auth::attempt` and has a "Remember me" option. It regenerates the session when you sign in, and returns a generic error that doesn't say whether the email exists.
- Login attempts are rate-limited to 5 per minute for each email and IP pair, with the lockout time shown to the user.
- `POST /logout` signs out, invalidates the session and regenerates the CSRF token.
- `/dashboard` is a placeholder page for signed-in users only, showing the user's name and a sign-out button, until real features exist.
- Views are Blade, with a `layouts/guest` layout, styled with Tailwind v4. No JavaScript framework.
- Password reset, registration and two-factor login are out of scope, and each needs its own decision.
- Feature tests cover: guest sees the login form, valid login, invalid login, rate limiting, logout, and the dashboard redirecting guests.

## Consequences
Taskora gets a working login with no new packages, built the same way as posbizcore. Password reset is not available until it is built, so users have to be created and given a password by a developer, for now with the seeder or tinker. If reset or two-factor login is needed soon, option 2 should be reconsidered in a new ADR.

## Approval and evidence
Approved by Charl on 2026-11-27 (Claude Code session, answer "Hand-built Blade").
Implemented in: commit 53fedc8 (branch feature/project-brain, see REL-5). Tests: tests/Feature/AuthenticatedSessionControllerTest.php, tests/Feature/DashboardTest.php.
