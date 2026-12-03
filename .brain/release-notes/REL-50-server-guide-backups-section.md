# Release note draft: Server guide covers backups, their schedule and restoring

- Created: 2026-12-03 09:14 Africa/Johannesburg
- Version/build: unversioned
- Release type: Patch
- Related PR/issue:
- Commit: 0a88878 (branch feature/card-reports)

Patch: documentation only.

## User-visible change
No user-visible change. `docs/Installation_on_server.md` gains section 17, "Backups". It covers what `docker/production/backup.sh` backs up and where (see REL-35, REL-36), installing the AWS CLI and credentials, a manual run, the cron entry for 02:00 and 14:00 South African time, retention through an S3 lifecycle rule, and a full restore. The deploy and rollback sections now point to it. Later sections are renumbered (Everyday commands is 18, Troubleshooting is 19).

## Security/compatibility impact
- Permissions: none.
- Migrations: none.
- Configuration (build or deploy steps): the guide describes a cron file `/etc/cron.d/i2wt-backup` on the server; this commit does not install it.
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed on branch feature/card-reports and fast-forwarded into main on 2026-12-03 (main at 09d3774). Not deployed yet. Documentation only; no tests run for it. Whether the cron entry is installed on the server is unknown.

## Customer release note (draft)
None: internal documentation.
