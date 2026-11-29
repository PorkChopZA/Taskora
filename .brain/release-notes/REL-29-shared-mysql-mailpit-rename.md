# Release note draft: Shared MySQL server, shared Mailpit and the i2wT name

- Created: 2026-11-29 20:30 Africa/Johannesburg
- Version/build: unversioned
- Release type: Major (the database engine changes from PostgreSQL to MySQL, and the app's name, commands and database names change)
- Related PR/issue:
- Commit: 0860f07 (branch main)

## User-visible change
The app is now called i2wT everywhere it shows its name. Nothing else changes for users.

## Security/compatibility impact
- Permissions: none. The database user `i2wt` has privileges only on its own database (ADR-21).
- Migrations: none new. The schema is rebuilt on MySQL with `php artisan migrate:fresh --seed`, or copied across as in `docs/developer-setup.md` section 4.
- Configuration (build or deploy steps): `.env` moves to `DB_CONNECTION=mysql`, `DB_HOST=shared-mysql`, `DB_DATABASE=i2wt_dev`, `DB_USERNAME=i2wt`, `MAIL_HOST=shared-mailpit`. The Compose project is now `i2wt` and joins the external `shared-db` network. The PHP image is rebuilt (`pdo_mysql` instead of `pdo_pgsql`). The console command is now `i2wt:create-platform-admin`.
- Browser storage: the collapsed-swimlanes key now starts with `i2wt:`, so saved collapsed states from before are forgotten once.
- API clients or integrations: none.

## Validation
Committed to main as 0860f07 and pushed. Full suite (`php artisan test`) passed, 540 tests, before the commit. ADR-21 is Accepted; ADR-22 and ADR-23 are still Draft (approval pending). Not deployed.

## Customer release note (draft)
**A new name: i2wT**

The task board now goes by i2wT. Your boards, cards and settings are unchanged.
