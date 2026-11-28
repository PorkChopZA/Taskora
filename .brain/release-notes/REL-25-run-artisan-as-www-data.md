# Release note draft: Setup guide runs Artisan as www-data

- Created: 2026-11-28 21:19 Africa/Johannesburg
- Version/build: unversioned
- Release type: Patch (developer documentation only)
- Related PR/issue:
- Commit: 8b10a5f (branch main)

## User-visible change
No user-visible change. For developers: `docs/developer-setup.md` now gives the test command as `docker compose exec -u www-data -e HOME=/tmp app php artisan test`, says to run file-writing Artisan commands as `www-data`, and gives the repair for root-owned files (KN-13).

## Security/compatibility impact
- Permissions: none.
- Migrations: none.
- Configuration (build or deploy steps): none. If a local app shows `touch(): Utime failed: Operation not permitted`, run `docker compose exec app chown -R www-data:www-data storage bootstrap/cache`.
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed directly on `main` and pushed to GitHub at Charl's request; no pull request or review. The local error was repaired with the chown above, after which the front page answered 200. The suite run as `www-data` gave the same results as before (513 passed, the same 4 known failures) and left no root-owned files.

## Customer release note (draft)
None needed: this changes developer documentation only.
