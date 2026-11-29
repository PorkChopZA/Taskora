# ADR: Rename the application from Taskora to i2wT

- Created: 2026-11-29 13:41 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Draft
- Supersedes: None

## Context
The application was named Taskora by mistake. Its name is i2wT. The name is used in two ways:

- As display text: `APP_NAME`, the README, docs, UI copy and error messages.
- As identifiers: the database `taskora_dev` and user `taskora` on the shared MySQL server (ADR-21), the Compose project name `taskora` (container prefix `taskora-`, see KN-1), the Artisan commands `taskora:create-platform-admin` and `taskora:browser-fixture`, the container key `taskora.current-client`, the `localStorage` key `taskora:collapsed-swimlanes:<board id>` (REL-22), and the mail sender `noreply@taskora.test` (ADR-22).

Past ADRs, release notes and knowledge notes describe what was true when they were written. `docs/brain-setup.md` ("Rules for every entry") says entries are corrected by adding new ones, not by rewriting them.

## Options considered
1. **Rename the display name and all identifiers to `i2wT` / `i2wt`.**
   - Advantages: one name everywhere; nothing left that still says Taskora.
   - Disadvantages: the database and user must be recreated or copied on the shared server; containers must be recreated under the new Compose project name; the Artisan command names change; each viewer's collapsed columns are forgotten once, because the `localStorage` key changes.
2. **Rename the code identifiers, but keep the `taskora_dev` database and `taskora` user.**
   - Advantages: no database work.
   - Disadvantages: the old name stays in `.env` and the setup guide for good.
3. **Rename the display name only.**
   - Advantages: no change in behaviour or infrastructure.
   - Disadvantages: Taskora stays in commands, containers, keys and the database, which keeps the wrong name in view of developers.

## Decision
Proposed: option 1. Charl chose it in a Claude Code session on 2026-11-29.

- Display name: `i2wT`. Lowercase identifiers: `i2wt`.
- Database `i2wt_dev`, user `i2wt` on `shared-mysql`, with the same privileges that ADR-21 gives `taskora` now.
- Compose project `name: i2wt`. Containers become `i2wt-app-1`, `i2wt-web-1` and `i2wt-queue-1`.
- Artisan commands `i2wt:create-platform-admin` and `i2wt:browser-fixture`.
- Container key `i2wt.current-client`. `localStorage` key `i2wt:collapsed-swimlanes:<board id>`.
- Mail sender `noreply@i2wt.test`.
- Existing `.brain/` entries keep the name Taskora. Only `.brain/README.md` is updated.
- Not changed in this repository: the GitHub repository URL (`PorkChopZA/Taskora`), the local folder name and the IDE project file.

## Consequences
Every developer must, once: create `i2wt_dev` and the `i2wt` user and copy the data across (see `docs/developer-setup.md`, section 4), set `DB_DATABASE` and `DB_USERNAME` in `.env`, remove the old containers with `docker compose -p taskora down`, and start the stack again. Until then, `.env` can keep pointing at `taskora_dev` and the app keeps working.

Scripts or notes that call `taskora:*` commands must use `i2wt:*`. Viewers lose their collapsed-column state once.

## Approval and evidence
Approval: pending.
Implemented in: not yet committed. Tests: `tests/Feature/CreatePlatformAdminTest.php`, `tests/Feature/BrowserFixtureTest.php` and `tests/Feature/Admin/ClientControllerTest.php` were updated, but not run (no PHP on the host and Docker was not reachable on 2026-11-29).
