# ADR: Install Laravel Boost for AI-assisted development

- Created: 2026-11-27 18:59 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: None

## Context
`CLAUDE.md` (section "Agent Setup") asked for Laravel Boost to be installed before any application changes. The sister repos posbizcore (its ADR-2) and posbiz use it. PHP is not installed on the host. It runs only in the `app` container.

## Options considered
1. Install `laravel/boost` as a dev dependency, with posbizcore's `boost.json` settings and its MCP server running in the `app` container.
   - Advantages: version-matched Laravel guidelines and skills for AI agents, plus MCP tools (docs search, schema, read-only queries). The same setup as posbizcore. Dev-only, so nothing ships to production.
   - Disadvantages: one more dev dependency. `boost:install` and `boost:update` rewrite the guidelines block in `CLAUDE.md` and `AGENTS.md`. The MCP server only works while the `app` container is running.
2. Do not install Boost.
   - Advantages: no extra dependency.
   - Disadvantages: agents work from generic Laravel knowledge, and the `CLAUDE.md` bootstrap instructions stay unresolved.

## Decision
Option 1.

- `laravel/boost` is in `require-dev`. Settings are in `boost.json`: guidelines and MCP on; Cloud, Nightwatch and Sail off; skills `infer-conventions`, `laravel-best-practices`, `testing-best-practices` and `tailwindcss-development`.
- Agents: Claude Code (`CLAUDE.md`, `.claude/skills/`, `.mcp.json`) and Junie (`AGENTS.md`, `.junie/`), which Boost detected from the JetBrains project files.
- Both MCP configs run `docker compose exec -T --user www-data app php artisan boost:mcp`, because there is no PHP on the host.
- The "Taskora project brain" section stays outside the `<laravel-boost-guidelines>` block, so Boost keeps it when it regenerates the files.

## Consequences
Agents get Laravel 13 guidance and tools that match this app's versions. The guidelines block must not be edited by hand, because Boost overwrites it. The MCP server needs the `app` container running under the `taskora` Compose project (see KN-1).

## Approval and evidence
Approved by Charl on 2026-11-27 (Claude Code session, answer "Install Boost first").
Implemented in: commit ecebf1e (branch feature/project-brain, see REL-4). Tests: none (dev tooling only).
