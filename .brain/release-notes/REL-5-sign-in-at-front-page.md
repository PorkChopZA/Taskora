# Release note draft: Sign in from the front page

- Created: 2026-11-27 19:02 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor (new feature; nothing existing breaks except the default Laravel welcome page, which is replaced)
- Related PR/issue:
- Commit: 53fedc8 (branch feature/project-brain)

## User-visible change
Opening Taskora now shows a sign-in form instead of the Laravel welcome page. Users sign in with their email and password, and can tick "Keep me signed in on this computer". After signing in they see a simple dashboard with their name and a "Sign out" button. Signed-in users who open the front page go straight to the dashboard.

After 5 failed attempts in a minute for the same email from the same address, sign-in is paused, and the form says how many seconds to wait.

There is no registration or password reset yet. Accounts are created by a developer (ADR-2).

## Security/compatibility impact
- Permissions: `/dashboard` and `POST /logout` require a signed-in user. `/` and `POST /login` are for guests only.
- Migrations: none. Uses the existing `users` table.
- Configuration (build or deploy steps): front-end assets must be built (`npm install && npm run build`) for pages to render. Node is not in the dev containers, so build with a Node container (see KN-2). `package-lock.json` is now committed.
- Browser storage: the session cookie as before, plus a "remember me" cookie when that box is ticked.
- API clients or integrations: none.

## Validation
Committed on branch `feature/project-brain`. Not pushed, merged or deployed.
`php artisan test`: 15 passed (42 assertions). Pint passed.
Checked by hand against the running app on http://localhost:8083: the form renders with its CSS; a wrong password shows "These credentials do not match our records."; the seeded test user signs in and reaches the dashboard; `/` redirects signed-in users to the dashboard; sign-out returns to `/`; `/dashboard` redirects guests to `/`.
ADR-2 approved by Charl on 2026-11-27. Not reviewed in a PR.
Update 2026-11-27 19:20 Africa/Johannesburg: merged into `main` by fast-forward to 130268e and pushed to GitHub, at Charl's request. No pull request or review.

## Customer release note (draft)
**Sign in to Taskora**

Taskora now opens on a sign-in page. Enter your email address and password to reach your dashboard, and tick "Keep me signed in" on your own computer to stay signed in. To protect your account, sign-in pauses briefly after several wrong passwords.
