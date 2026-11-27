# Release note draft: Laravel Boost installed for development

- Created: 2026-11-27 19:00 Africa/Johannesburg
- Version/build: unversioned (laravel/boost v2.10.4)
- Release type: Patch (dev tooling only)
- Related PR/issue:
- Commit: ecebf1e (branch feature/project-brain)

## User-visible change
No user-visible change.

For developers: Laravel Boost guidelines are now in `CLAUDE.md` and `AGENTS.md`, its skills are in `.claude/skills/` and `.junie/skills/`, and its MCP server runs in the `app` container (ADR-3).

## Security/compatibility impact
- Permissions: none.
- Migrations: none.
- Configuration (build or deploy steps): `laravel/boost` is a dev dependency. Production installs with `composer install --no-dev` don't include it. The MCP server needs the `app` container running under the `taskora` Compose project.
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed on branch `feature/project-brain`. Not pushed, merged or deployed. `boost:install` completed without errors. The MCP server was not started, because the running containers still use the old `posbiz` project name (KN-1). Not reviewed.
Update 2026-11-27 19:05 Africa/Johannesburg: after the containers were recreated as `taskora-app-1` and `taskora-web-1`, the MCP server connected from Claude Code, and its `get-absolute-url` tool returned http://localhost:8083.
Update 2026-11-27 19:20 Africa/Johannesburg: merged into `main` by fast-forward to 130268e and pushed to GitHub, at Charl's request. No pull request or review.

## Customer release note (draft)
None needed. This is an internal change with no effect on customers.
