# Release note draft: Foundations for clients and invitations (Phase 0)

- Created: 2026-11-27 19:34 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor (new console command and dev mail service; the users table changes shape)
- Related PR/issue:
- Commit: 9915f63 (branch feature/phase-0-foundations)

## User-visible change
No change for people using the app. Sign-in and the dashboard work as before.

For developers and operators:
- User IDs are now UUIDv7 instead of integers, and users have an `is_platform_admin` flag (ADR-6).
- `php artisan taskora:create-platform-admin` creates a platform administrator (name, email, password of at least 12 characters), or promotes an existing user without changing their password. This is the only way to create one.
- `db:seed` now also creates a development platform administrator, `admin@example.com`, with the factory password.
- Development email goes to Mailpit, with its web UI at http://localhost:8026.

## Security/compatibility impact
- Permissions: `is_platform_admin` can't be set by mass assignment, so web forms can never grant it. Nothing checks the flag yet; Phase 1 adds the admin area.
- Migrations: the default users migration was edited (UUID `users.id`, UUID `sessions.user_id`, new `is_platform_admin` column). Existing databases must be rebuilt with `php artisan migrate:fresh --seed`, which deletes all data. Done on the local `taskora_dev` on 2026-11-27 with Charl's approval. No other environment exists yet.
- Configuration (build or deploy steps): `.env` needs `MAIL_MAILER=smtp`, `MAIL_HOST=mailpit`, `MAIL_PORT=1025` and `MAIL_FROM_ADDRESS="noreply@taskora.test"` (see `.env.example`). Start Mailpit with `docker compose up -d mailpit`. Production mail settings are not decided yet.
- Browser storage: existing sessions were cleared by the rebuild, so everyone signed in again.
- API clients or integrations: none.

## Validation
Committed on branch `feature/phase-0-foundations`. Not pushed, merged or deployed.
`php artisan test`: 27 passed (96 assertions), including 7 new tests for the command. Pint passed.
Against the running app: both seeded users have UUIDv7 IDs; `admin@example.com` signs in and the session row stores the user's UUID; a test email sent through the app reached Mailpit from `noreply@taskora.test`; the `taskora` role still owns every table.
Not reviewed in a PR.
Update 2026-11-27 20:15 Africa/Johannesburg: merged into `main` by fast-forward to 4753dda and pushed to GitHub, at Charl's request. No pull request or review. The full suite passed (247 tests) on that commit before the merge.

## Customer release note (draft)
None needed. This is internal groundwork with no customer-facing change.
