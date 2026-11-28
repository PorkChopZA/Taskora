# Release note draft: Development mail goes to the ideas2web Mailpit

- Created: 2026-11-28 15:13 Africa/Johannesburg
- Version/build: unversioned
- Release type: Patch (development environment change only)
- Related PR/issue:
- Commit: 4ff8bc0 (branch CB/Styling-uptdates)

## User-visible change
No user-visible change in the app. For developers: Taskora no longer runs its own Mailpit on port 8026. Development mail now lands in the ideas2web stack's Mailpit at http://localhost:8025, sent from `noreply@taskora.test` (ADR-16).

## Security/compatibility impact
- Permissions: none.
- Migrations: none.
- Configuration (build or deploy steps): set `MAIL_HOST=ideas2web-mailpit-1` in `.env` (see `.env.example`), start the ideas2web stack before Taskora, then run `docker compose up -d --remove-orphans` to remove the old `taskora-mailpit-1` container. `app` and `queue` now join the external `ideas2web_default` network. Production mail settings are unchanged (still not decided).
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed on branch CB/Styling-uptdates, not merged. No PHP code changed, so no test suite was run. After recreating the containers, `app` and `queue` were on `ideas2web_default`, the app read `ideas2web-mailpit-1` as its SMTP host, and a test email sent with tinker arrived in the ideas2web Mailpit (found through its search API) from `noreply@taskora.test`. Approved by Charl (ADR-16). Not deployed.

## Customer release note (draft)
None needed: this change affects only the development environment.

Update 2026-11-28 20:12 Africa/Johannesburg: merged into `main` by fast-forward to ac8d26f and pushed to GitHub, at Charl's request. No pull request or review. On that commit `php artisan test` had 513 passed and 4 failed (`tests/Feature/SanitizedHtmlTest.php` three, `tests/Feature/ConvertCardDescriptionsMigrationTest.php` one); those 4 came in with the earlier styling commit c4f0ad7 and were not fixed before the merge.
