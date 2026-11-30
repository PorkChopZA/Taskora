# Release note draft: Live server guide updated for the Ideas2Web side and the Origin certificate

- Created: 2026-11-30 18:12 Africa/Johannesburg
- Version/build: unversioned
- Release type: Patch
- Related PR/issue:
- Commit: 4530ce3 (branch main)

## User-visible change
No user-visible change. Documentation only, in `docs/Installation_on_server.md` and ADR-25:
- Section 12 now summarises the Ideas2Web changes (Ideas2Web ADR-57): the `edge` network, the nginx proxy block for `taskboard.i2w.co.za`, and `taskboard` as a reserved word so the Cloudflare Worker passes it to the server. It adds the steps to deploy them, including the Worker.
- Section 13: the current Cloudflare Origin certificate covers only `app.i2w.co.za` and `staging.i2w.co.za`, so a new certificate that includes `taskboard.i2w.co.za` must replace it on both Ideas2Web servers. Without it, the taskboard shows Cloudflare error 526.
- Port 443 is already limited to Cloudflare's IP ranges by the security group, so it is no longer listed as a recommendation.
- ADR-25's Consequences section is updated to match.

## Security/compatibility impact
- Permissions: none.
- Migrations: none.
- Configuration (build or deploy steps): documentation of server steps only; nothing in the app changes.
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed directly to main as 4530ce3. Documentation only; no tests apply. The changes were written by Charl; Claude Code committed them. The statements about the Ideas2Web certificate and security group come from the Ideas2Web guide and were not checked from this repository.

## Customer release note (draft)
No customer release note; this is an internal documentation change.
