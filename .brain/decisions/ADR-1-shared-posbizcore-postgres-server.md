# ADR: Use the shared posbizcore PostgreSQL server

- Created: 2026-11-27 18:52 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Draft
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
Proposed: option 1, because it is how the environment is already set up.

- The `app` service joins the external `posbizcore_default` network and connects to `postgres:5432`.
- Taskora uses only its own databases (`taskora_dev`, and later a test database if one is needed).
- PHPUnit keeps using in-memory SQLite (`phpunit.xml`).

Option 3 is a small step up from option 1 if access between projects becomes a concern.

## Consequences
Setup is lighter, and the three projects share one database server. The posbizcore stack must be running before Taskora starts. Wiping posbizcore's volume also wipes Taskora's data. Taskora's database user can reach the other projects' databases.

## Approval and evidence
Approval: pending.
Configuration: `docker-compose.yml`, `.env.example`, `docs/developer-setup.md` section 4. Tests: none.
