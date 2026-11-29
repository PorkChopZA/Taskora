# ADR: Move from the shared posbizcore PostgreSQL server to the shared MySQL server

- Created: 2026-11-28 22:07 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: ADR-1

## Context
ADR-1 put Taskora's development database on the posbizcore stack's PostgreSQL server (`posbizcore-postgres-1`), reached over the external `posbizcore_default` network. That made Taskora depend on another project's stack: it could not start without posbizcore, `docker compose down -v` in posbizcore wiped Taskora's data, and posbizcore set the Postgres version.

There is now a shared MySQL server on this machine: container `shared-mysql` (image `mysql:8.0`, compose project `shared-db`), on the Docker network `shared-db` with the aliases `shared-mysql` and `mysql`, and published on host port 3306. Charl has asked to stop using the posbizcore Postgres server.

A check of the code found nothing Postgres-specific. All queries use Eloquent or the query builder. The few raw fragments (`lower(name) = ?`, `orderByRaw('due_on is null')`, `CURRENT_TIMESTAMP`) also work on MySQL. UUID keys, `lockForUpdate()` and the `bigInteger` position columns work on InnoDB. PHPUnit already uses in-memory SQLite (`phpunit.xml`), so the tests do not depend on the server.

Project rules that apply: CLAUDE.md "Application Structure & Architecture" says not to change dependencies without approval. Here that means the `pdo_mysql` PHP extension in the Docker image.

## Options considered
1. Use the shared MySQL server with a dedicated `taskora` user that has privileges only on `taskora_dev`.
   Advantages: no dependency on posbizcore; no extra container; Taskora cannot read or change other projects' databases (the same isolation as ADR-1 option 3).
   Disadvantages: a one-off step to create the user and database on the shared server; Taskora now depends on the `shared-db` stack; MySQL 8.0 is set by that stack.
2. Use the shared MySQL server as its root (or another shared) user.
   Advantages: no setup step.
   Disadvantages: Taskora could reach every database on the server; a mistake could drop other projects' data.
3. Run Taskora's own `mysql` service in `docker-compose.yml`.
   Advantages: self-contained; Taskora picks its own version; data is isolated.
   Disadvantages: another container and volume; needs a host port other than 3306; doesn't use the shared server that was just set up for this.
4. Stay on the posbizcore Postgres server (ADR-1).
   Advantages: no work.
   Disadvantages: keeps the posbizcore dependency that Charl wants to remove.

## Decision
Option 1: use the shared MySQL server (`shared-mysql`) with a dedicated `taskora` user.

- The `app` and `queue` services join the external `shared-db` network instead of `posbizcore_default`. The `posbizcore` network is removed from `docker-compose.yml`.
- `.env` / `.env.example`: `DB_CONNECTION=mysql`, `DB_HOST=shared-mysql`, `DB_PORT=3306`, `DB_DATABASE=taskora_dev`, `DB_USERNAME=taskora`.
- The database is `taskora_dev`, with charset `utf8mb4` and collation `utf8mb4_unicode_ci` (Laravel's defaults in `config/database.php`).
- The `taskora` user gets `ALL PRIVILEGES ON taskora_dev.*` only. It has no global privileges and no access to other databases.
- `docker/php/Dockerfile` installs `pdo_mysql` instead of `pdo_pgsql`.
- The schema is rebuilt with `php artisan migrate:fresh --seed`. Existing Postgres development data is not copied over.
- PHPUnit keeps using in-memory SQLite.
- The `taskora` password lives only in each developer's `.env`. It is never committed.
- `docs/developer-setup.md` replaces the Postgres role setup with the MySQL user and database setup.

## Consequences
Taskora no longer needs the posbizcore stack running, and posbizcore's volumes no longer hold Taskora's data. It now needs the `shared-db` stack instead.

Behaviour changes to know about:
- `utf8mb4_unicode_ci` ignores case and accents in `=` comparisons and unique indexes. For example, the `labels` unique index on `(board_id, name)` treats "Bug" and "bug" as the same name, and email lookups become case-insensitive. The application already compares these names and emails with `lower()`, so this is mostly what it intended. But the database now enforces it too.
- MySQL does not abort the surrounding transaction after a failed insert. The limitation noted in ADR-18 no longer applies. The code doesn't need to change.
- The tests run on SQLite, so they prove neither Postgres nor MySQL behaviour. After the switch, the app is checked by hand against MySQL.

The old `taskora_dev` database and `taskora` role on the posbizcore Postgres server can be dropped once the switch is confirmed. Charl decides when.

## Approval and evidence
Approved by Charl on 2026-11-28 (Claude Code session).
Implemented in 0860f07 (main). Tests: the existing suite (runs on SQLite), 540 passed on 2026-11-29.
