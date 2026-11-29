# ADR: Use the shared posbizcore PostgreSQL server with a dedicated taskora role

- Created: 2026-11-27 18:52 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Superseded by ADR-21
- Supersedes: None

## Context
Taskora needs a PostgreSQL database for local development. The posbizcore stack already runs a PostgreSQL server on this machine (`posbizcore-postgres-1`, published on `127.0.0.1:5432`), and the posbiz project already uses it with its own database.

Taskora's `.env` was set up to use that server (`DB_HOST=postgres`, `DB_DATABASE=taskora_dev`, `DB_USERNAME=posbizcore`), and `docker-compose.yml` joins the external `posbizcore_default` network. This ADR records that choice so it can be approved or changed.

## Options considered
1. Use the posbizcore Postgres server, with a separate `taskora_dev` database.
   Advantages: no extra container or port; one Postgres version to maintain; matches how posbiz works.
   Disadvantages: Taskora cannot start without the posbizcore stack; Taskora uses posbizcore's database user, so it has access to the other projects' databases; `docker compose down -v` in posbizcore deletes Taskora's data too; the Postgres version is set by another repo.
2. Run Taskora's own `postgres` service in `docker-compose.yml`.
   Advantages: Taskora is self-contained and can pin its own version; no shared credentials; data is isolated.
   Disadvantages: another container and volume; needs a host port other than 5432 (for example 5433) if it is published.
3. Use the posbizcore server, but with a dedicated `taskora` role that owns only `taskora_dev`.
   Advantages: same as option 1, with Taskora no longer able to reach the other projects' databases.
   Disadvantages: a one-off role setup step on the shared server; still depends on the posbizcore stack.

## Decision
Option 3: use the posbizcore Postgres server, with a dedicated `taskora` role that owns only Taskora's databases.

- The `app` service joins the external `posbizcore_default` network and connects to `postgres:5432` as `taskora`.
- The `taskora` role has `LOGIN` only: no superuser, no `CREATEDB`, no `CREATEROLE`.
- `taskora` owns `taskora_dev`, its `public` schema, and every table and sequence in it.
- `CONNECT` and `TEMPORARY` on `taskora_dev` are revoked from `PUBLIC`, so other projects' roles cannot connect to it. `posbizcore` is a superuser and can still reach it.
- Taskora uses only its own databases (`taskora_dev`, and later a test database if one is needed). PHPUnit keeps using in-memory SQLite (`phpunit.xml`).
- The `taskora` password lives only in each developer's `.env`. It is never committed.

## Consequences
Taskora cannot read or change the posbiz or posbizcore data, and a mistake in Taskora cannot drop their databases. Setup gains a one-off step to create the role (`docs/developer-setup.md` section 4).

Still true from option 1: the posbizcore stack must be running before Taskora starts; `docker compose down -v` in posbizcore wipes Taskora's data too; and the Postgres version (17) is set by the posbizcore repo.

`taskora` can still open a connection to the other databases, because they keep the default `CONNECT` grant to `PUBLIC`. It sees no tables there (checked on posbiz_dev and posbizcore_dev). Revoking that grant is up to those projects.

## Approval and evidence
Approved by Charl on 2026-11-27 (Claude Code session, choosing option 3: "a dedicated taskora user would be good").
Applied to the local shared server on 2026-11-27: role created, ownership of `taskora_dev` and its objects transferred, `PUBLIC` connect revoked. Checked with `php artisan migrate:status` (connects as `taskora@taskora_dev`) and by querying posbiz_dev and posbizcore_dev as `taskora` (0 tables visible).
Implemented in: commit 89dbad0 (branch feature/project-brain, see REL-3). Tests: none (configuration only; `phpunit.xml` uses SQLite).
