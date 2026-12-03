# Release note draft: Public landing page, self-service sign-up and new sign-in pages

- Created: 2026-12-03 14:13 Africa/Johannesburg
- Version/build: unversioned
- Release type: Major (a significant new capability: anyone can now create an account and organisation; sign-in moves from / to /login)
- Related PR/issue:
- Commit: 6989ded (branch feature/landing-page-and-sign-up)

## User-visible change
- `/` is now a public landing page: a hero, the features, the plans with their prices and limits (read live from the plans table, so changes on Admin → Plans show at once), and links to sign in and create an account. Signed-in users who open `/` go to their dashboard.
- Sign-in moves to `/login`. The route name is unchanged, so every existing link and redirect still works; bookmarks to `/` now show the landing page.
- New `/register`: your name, email, organisation and password. It creates the account, a client for the organisation on the Free plan, and makes the person its administrator, then opens the client's home page. The client's slug comes from the organisation name, with `-2`, `-3`… added if it is taken or reserved. An email that already has an account is refused, with links to sign in or reset the password.
- Sign-in and sign-up use a new split layout: an illustration and headline on the left (wide screens), the form on the right, on a teal background with Charl's stencils (outlined clouds on sign-in, waves along the bottom on sign-up). The shapes drift gently, and stop for people who turn off motion.
- The Plan page's list of what each plan includes is unchanged in wording; it now comes from the same code as the landing page.

## Security/compatibility impact
- Permissions: anyone can now create a client (ADR-35). Sign-up is limited to 5 attempts an hour per IP address. Email addresses are not verified at sign-up; Free's limits contain misuse, and suspending a client remains the remedy.
- Migrations: none.
- Configuration (build or deploy steps): rebuild the front-end assets (part of the image build). New images under `public/images/landing/`.
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed on branch feature/landing-page-and-sign-up and fast-forwarded into main on 2026-12-03 (main at 94f3be4). Pushed to origin on 2026-12-03; not deployed yet. Full suite passed locally: 780 tests. New tests: `tests/Feature/LandingPageTest.php`, `tests/Feature/RegisteredUserControllerTest.php`; `tests/Feature/AuthenticatedSessionControllerTest.php` now covers `/login` and the showcase layout. The stock `tests/Feature/ExampleTest.php` was removed (LandingPageTest covers `/`).

On 2026-12-03 the sign-in and sign-up pages were screenshotted at 1440 wide in headless Chrome against the local app; the layout, stencils and illustration showed as intended.

Also in this commit, for development only: `database/seeders/ScreenshotDemoSeeder.php` fills an empty client named "My Kanban" with demo people, boards and history for screenshots. It is not called by `DatabaseSeeder`.

## Customer release note (draft)
**Sign up and start for free**
You can now create an i2wT account yourself: choose a name for your team, and you're on the Free plan straight away with your first board. Our new home page shows what i2wT does and compares the plans, and signing in has a fresh look.
