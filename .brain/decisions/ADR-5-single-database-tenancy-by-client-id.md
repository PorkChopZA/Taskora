# ADR: Multi-tenancy with one database and a client_id on every tenant table

- Created: 2026-11-27 19:27 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: None

## Context
Charl described Taskora as a multi-tenant Kanban app: a platform administrator creates clients, and each client's people work on their own boards (`docs/plan-v0.1-multi-tenant-kanban.md`). Each client's data must be invisible to the others. Taskora uses one PostgreSQL database, `taskora_dev`, on the shared posbizcore server, through a `taskora` role that cannot create databases (ADR-1). There is no tenancy code yet.

## Options considered
1. **One database, a `client_id` column on every tenant table, the client in the URL path (`/{client:slug}/...`).** Middleware resolves the client and checks membership; a `BelongsToClient` model trait adds a global scope and fills `client_id`; policies check every action.
   - Advantages: no package; simple migrations and backups; works with the `taskora` role as it is; cross-client reporting for platform admins is easy; the URL always says which client you're in.
   - Disadvantages: isolation depends on code discipline. One missed scope leaks data, so every endpoint needs an isolation test. Noisy clients share tables and indexes.
2. **A database per client, with a package such as `stancl/tenancy`.**
   - Advantages: the strongest isolation; per-client backup and restore.
   - Disadvantages: a large dependency; the `taskora` role would need `CREATEDB` (against ADR-1); migrations run once per client; much heavier for a small app.
3. **A PostgreSQL schema per client.**
   - Advantages: strong isolation in one database.
   - Disadvantages: needs `search_path` switching on every request and per-schema migrations; poorly supported in Laravel without a package.

## Decision
Proposed: option 1.

- Every tenant table has a non-null `client_id` foreign key and an index that starts with `client_id` where it is queried.
- Tenant routes live under `/{client:slug}`. Middleware loads the client, refuses suspended clients, requires an active membership (platform administrators may enter any client), and binds the current client in the container.
- Tenant models use a `BelongsToClient` trait: a global scope to the current client, and `client_id` set automatically on create.
- Models resolved from route parameters must belong to the current client; otherwise the response is 404.
- Every tenant endpoint has a feature test showing that a member of another client gets 404.
- Queued jobs and console commands that touch tenant data take the client explicitly. They never rely on the current request.

## Consequences
Development stays simple and the database setup doesn't change. In return, isolation is enforced by code and tests, not by the database. If a client later needs physical separation, moving them out means an export and import, not a configuration change.

## Approval and evidence
Approved by Charl on 2026-11-27 (Claude Code session, answer "Approve all four").
Implemented in: not yet (see the phases in `docs/plan-v0.1-multi-tenant-kanban.md`).
