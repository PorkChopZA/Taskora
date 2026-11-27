# Release note draft: Plan for multi-tenant Kanban (v0.1)

- Created: 2026-11-27 19:34 Africa/Johannesburg
- Version/build: unversioned
- Release type: Patch (planning documents only)
- Related PR/issue:
- Commit: 07ab68a (branch feature/phase-0-foundations)

## User-visible change
No user-visible change.

Adds `docs/plan-v0.1-multi-tenant-kanban.md`, the plan for turning Taskora into a multi-tenant Kanban app (clients, invitations, boards, swimlanes and cards, in phases 0 to 6), and ADR-5 to ADR-8 with the decisions it relies on. Charl approved the plan and all four ADRs on 2026-11-27.

## Security/compatibility impact
- Permissions: none yet. The plan sets the rules: tenant routes return 404 to other clients, and every endpoint gets an isolation test.
- Migrations: none.
- Configuration (build or deploy steps): none.
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed on branch `feature/phase-0-foundations`. Not pushed, merged or deployed. Documents only; no tests apply. Not reviewed in a PR.
Update 2026-11-27 20:15 Africa/Johannesburg: merged into `main` by fast-forward to 4753dda and pushed to GitHub, at Charl's request. No pull request or review. The full suite passed (247 tests) on that commit before the merge.

## Customer release note (draft)
None needed. This is an internal planning change.
