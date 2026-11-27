# Release note draft: Dedicated database user for Taskora

- Created: 2026-11-27 18:56 Africa/Johannesburg
- Version/build: unversioned
- Release type: Patch (configuration and setup change; no application behaviour changed)
- Related PR/issue:
- Commit: 89dbad0 (branch feature/project-brain)

## User-visible change
No user-visible change.

For developers: Taskora connects to the shared Postgres server as its own `taskora` user, not as `posbizcore`. New setups follow the role creation steps in `docs/developer-setup.md` section 4, and `.env.example` uses `DB_USERNAME=taskora`.

## Security/compatibility impact
- Permissions: the new `taskora` role is `LOGIN` only (no superuser, `CREATEDB` or `CREATEROLE`). It owns `taskora_dev` and everything in it. `CONNECT` and `TEMPORARY` on `taskora_dev` are revoked from `PUBLIC`. Taskora can no longer read or change the posbiz or posbizcore data (see ADR-1).
- Migrations: none. Existing tables in `taskora_dev` were handed to `taskora`, not recreated, and no data was lost.
- Configuration (build or deploy steps): each developer must create the `taskora` role and set `DB_USERNAME=taskora` and its password in `.env`. On this machine that is already done, and the password is in the local `.env` only.
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed on branch `feature/project-brain`. Not pushed, merged or deployed.
Role and ownership changes applied to the local posbizcore Postgres server. `php artisan migrate:status` connects as `taskora@taskora_dev`, and all 3 migrations show as run. As `taskora`, posbiz_dev and posbizcore_dev show 0 tables. `php artisan test` passed (2 tests, 2 assertions).
ADR-1 approved by Charl on 2026-11-27. Not yet reviewed in a PR.
Update 2026-11-27 19:20 Africa/Johannesburg: merged into `main` by fast-forward to 130268e and pushed to GitHub, at Charl's request. No pull request or review.

## Customer release note (draft)
None needed. This is an internal change with no effect on customers.
