# ADR: Send development mail to the ideas2web Mailpit

- Created: 2026-11-28 15:09 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: None

## Context
Plan v0.1 Q4 (`docs/plan-v0.1-multi-tenant-kanban.md`) gave Taskora its own Mailpit container, with its web UI on host port 8026 (REL-8). The ideas2web stack on this machine already runs a Mailpit (`ideas2web-mailpit-1`, web UI on port 8025), so there are two inboxes to watch. Charl asked to use the existing one.

ideas2web publishes only Mailpit's web UI to the host. Its SMTP port (1025) is reachable only on the `ideas2web_default` Docker network, where the container answers to `ideas2web-mailpit-1` and `mailpit`. Taskora already joins another project's network for Postgres (ADR-1). Invitations are sent straight away, not queued (REL-10), so a missing mail server shows up as an error in the request.

## Options considered
1. **Keep Taskora's own Mailpit on 8026.**
   - Advantages: Taskora starts without ideas2web; Taskora's mail is kept separate.
   - Disadvantages: two Mailpit containers and two inboxes on one machine; uses another host port.
2. **Use the ideas2web Mailpit through its Docker network.** `app` and `queue` join the external `ideas2web_default` network and send to `ideas2web-mailpit-1:1025`.
   - Advantages: one inbox at http://localhost:8025; one fewer container; frees port 8026; same pattern as ADR-1.
   - Disadvantages: Taskora can't start unless the ideas2web stack is running (the external network must exist); sending an invitation fails if that Mailpit is down; mail from both apps shares one inbox; Taskora's containers can reach the other ideas2web services on that network.
3. **Use the ideas2web Mailpit through the host.** Ask ideas2web to publish SMTP 1025 and send to `host.docker.internal:1025`.
   - Advantages: no shared Docker network; Taskora still starts without ideas2web.
   - Disadvantages: needs a change in the ideas2web repo; `host.docker.internal` needs extra setup on Linux; mail still fails when ideas2web is down.

## Decision
Proposed: option 2.

- Remove the `mailpit` service from `docker-compose.yml`.
- Add `ideas2web_default` as an external network, joined by `app` and `queue` only.
- Set `MAIL_HOST=ideas2web-mailpit-1` and keep `MAIL_PORT=1025` in `.env` and `.env.example`. Use the container name, not `mailpit`, so the host name is not ambiguous.
- Update `docs/developer-setup.md`: start ideas2web before Taskora, and read mail at http://localhost:8025.
- Mail from Taskora is identified by its sender, `noreply@taskora.test`.

## Consequences
One inbox for development mail, and port 8026 is free. Taskora now depends on two other stacks (posbizcore for Postgres and ideas2web for mail) being up before `docker compose up`. If ideas2web is removed or renames its network or container, Taskora's mail settings must change; going back to option 1 would need a new ADR.

## Approval and evidence
Approved by Charl on 2026-11-28 (Claude Code session, answer "yes").
Implemented in: commit 4ff8bc0 (branch CB/Styling-uptdates, see REL-20). Tests: none (configuration only); checked with a test email to the ideas2web Mailpit.
