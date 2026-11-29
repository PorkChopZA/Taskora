# ADR: Send development mail to the shared Mailpit

- Created: 2026-11-28 22:51 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Draft
- Supersedes: ADR-16

## Context
ADR-16 sent Taskora's development mail to the ideas2web stack's Mailpit (`ideas2web-mailpit-1`), reached over the external `ideas2web_default` network. That Mailpit no longer runs. Sending mail failed with `getaddrinfo for ideas2web-mailpit-1 failed: Name or service not known`.

Mailpit now runs in the `shared-db` stack, next to the shared MySQL server (ADR-21): container `shared-mailpit` (image `axllent/mailpit:v1.33.0`), on the `shared-db` network. Its web UI is published on host port 8025, and SMTP on `127.0.0.1:1025`. Taskora's `app` and `queue` already join `shared-db` for MySQL (ADR-21), and from `app` the host `shared-mailpit:1025` answers `220 Mailpit ESMTP Service ready`.

ADR-16 is accepted, so per `docs/brain-setup.md` (Step 4, point 4) the change is recorded in a new ADR instead of rewriting it.

## Options considered
1. **Use the shared Mailpit over the `shared-db` network.** Send to `shared-mailpit:1025` and drop the `ideas2web_default` network.
   - Advantages: no new network, since `shared-db` is already joined; Taskora no longer needs the ideas2web stack at all; Taskora's containers can no longer reach the other ideas2web services; same inbox at http://localhost:8025.
   - Disadvantages: mail now depends on the `shared-db` stack, like the database; mail from every project on this machine shares one inbox.
2. **Use the shared Mailpit through the host.** Send to `host.docker.internal:1025`, which `shared-db` now publishes on `127.0.0.1`.
   - Advantages: does not depend on the Docker network name.
   - Disadvantages: `host.docker.internal` needs an `extra_hosts` entry on Linux; a port bound to `127.0.0.1` on the host may not be reachable from containers; Taskora already depends on the `shared-db` network for MySQL anyway.
3. **Go back to Taskora's own Mailpit (ADR-16 option 1).**
   - Advantages: Taskora's mail is kept separate; no outside dependency for mail.
   - Disadvantages: a second Mailpit container and inbox; needs a host port other than 8025.

## Decision
Proposed: option 1.

- Set `MAIL_HOST=shared-mailpit` and keep `MAIL_PORT=1025` in `.env` and `.env.example`. Use the container name, not `mailpit`, so the host name is not ambiguous.
- Remove the `ideas2web` network from `docker-compose.yml` and from the `app` and `queue` services.
- Update `docs/developer-setup.md`: mail goes to the `shared-db` stack's Mailpit; Taskora no longer needs the ideas2web stack.
- Mail from Taskora is still identified by its sender, `noreply@taskora.test`.

## Consequences
Taskora now depends on one other stack (`shared-db`) for both its database and its mail, instead of on ideas2web for mail. If `shared-db` renames its network or the `shared-mailpit` container, Taskora's mail settings must change.

After changing `MAIL_HOST`, clear the config cache and run `php artisan queue:restart`, or the queue worker keeps the old host. Mail that already failed must be retried with `php artisan queue:retry all`.

## Approval and evidence
Approval: pending.
Implemented in: not yet committed. Tests: none (configuration only); SMTP greeting from `shared-mailpit:1025` checked from the `app` container.
