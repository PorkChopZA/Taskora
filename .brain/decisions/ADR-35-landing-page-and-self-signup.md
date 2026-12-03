# ADR: Public landing page at the root URL and self-service sign-up

- Created: 2026-12-03 13:30 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: ADR-2 (only the part that puts the sign-in form at `/`)

## Context
Charl asked for a landing page: a hero section, the features i2wT offers, and the plans available (ADR-33), with links to the login and register pages and placeholder images he will replace later.

Two things in the current design stand in the way:

- ADR-2 puts the sign-in form at `/` (route `login`). A landing page needs that address.
- There is no registration. ADR-6 makes clients through platform administrators only, and people join a client by invitation. A "Register" link needs somewhere to go.

On 2026-12-03, Charl picked these answers in the Claude Code session:
- Register link: build self-signup.
- URL: put the landing page at `/` and move the login form to `/login`.
- Plan data: read it live from the `plans` table.

`Client::RESERVED_SLUGS` already includes `login` and `register`, so neither route can clash with a client slug.

## Options considered
1. **Landing page at `/`, login form at `GET /login`, self-signup at `/register` that creates a client on Free.**
   - Advantages: visitors land on a page that explains the product. Anyone can try i2wT without waiting for an administrator. Free's limits (1 board, 1 person, ADR-33) keep the cost of fake sign-ups low. The route name `login` stays the same, so every `route('login')` keeps working.
   - Disadvantages: anyone can create clients, so sign-up needs rate limiting. Old bookmarks to `/` show the landing page instead of the form, which is one click from sign-in. Email addresses are not verified at sign-up.
2. **Landing page at `/welcome`, login stays at `/`, and "Register" goes to a holding page or a contact link.**
   - Advantages: no changes to auth routes. Clients are still created only by administrators.
   - Disadvantages: visitors don't see the landing page unless they're sent to it. Nobody can start using i2wT without help. Charl chose against this.

## Decision
Option 1.

**Routes**
- `GET /` (route `home`): guests see the landing page; signed-in users are redirected to `/dashboard`.
- `GET /login` (route `login`) shows the sign-in form; `POST /login` (`login.store`) is unchanged. Both are guest-only.
- `GET /register` (route `register`) and `POST /register` (`register.store`) are guest-only. `POST` is limited to 5 attempts per hour per IP address.

**Landing page**
- A Blade view `welcome` with its own marketing layout (not the app sidebar), styled with the existing Tailwind tokens (teal `primary`, ADR-28) and `x-brand-mark`.
- Sections: a header with Sign in and Get started links, the hero, features, plans, a closing call to action and a footer.
- Placeholder images are SVG files in `public/images/landing/`. You replace one by putting a file with the same name in that folder; changing the extension means a one-line change in the view.
- Plans come from `Plan::query()->ordered()`. Each card shows the plan's name, its price per month (and per year if set), and its limits put into words. A plan with no price shows "Pricing coming soon", and only active plans offer "Get started". Prices are shown in ZAR, as stored.

**Sign-up**
- Fields: your name, email, password (with confirmation, `Password::defaults()`), and organisation name.
- Sign-up creates, in one transaction: the user; a client named after the organisation; and an `Admin` membership for the user. The client has no subscription, so it starts on Free (ADR-33).
- The slug comes from the organisation name (`Str::slug`). If that slug is too short, all digits, reserved or already taken, a number is added (`-2`, `-3`, …). Platform administrators can change it later.
- `clients.created_by` is the new user.
- The user is signed in and taken to the client's home page.
- An email address that already has an account is refused with a message linking to sign-in and password reset.
- Email verification is not added now. `email_verified_at` stays null for self-sign-ups, while invitation sign-ups still set it (ADR-6). If verification is needed later, it gets its own ADR.

**Tests**
- Feature tests cover: guests seeing the landing page with the plans and the links; signed-in users being redirected; the login form at `/login`; sign-up creating the user, the Free client and the Admin membership; slug collisions and reserved slugs; validation; an existing email; and the rate limit.

## Consequences
- Visitors see what i2wT does and can sign up straight away. Platform administrators still create clients by hand when they want to.
- Anyone can now create clients, so the platform's client list will grow without an administrator's say. Suspending a client (existing feature) remains the remedy for abuse.
- Bookmarks to `/` now show the landing page. Existing tests that call `get('/')` for the form move to `/login`.
- Unverified emails mean someone could sign up with an address that isn't theirs. Free's limits contain the damage, and password reset still goes to the real owner.

## Approval and evidence
Approved by Charl on 2026-12-03 (Claude Code session, answer "Approve as written").
Implemented in: commit 6989ded (branch feature/landing-page-and-sign-up, see REL-56). Tests: tests/Feature/LandingPageTest.php, tests/Feature/RegisteredUserControllerTest.php, tests/Feature/AuthenticatedSessionControllerTest.php.
