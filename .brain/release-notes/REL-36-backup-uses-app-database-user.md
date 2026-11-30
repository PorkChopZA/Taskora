# Release note draft: Production backup connects as the app's database user

- Created: 2026-11-30 18:11 Africa/Johannesburg
- Version/build: unversioned
- Release type: Patch
- Related PR/issue:
- Commit: 6aebf3e (branch main)

## User-visible change
No user-visible change. Fixes `docker/production/backup.sh` (REL-35), which failed on the live server with `mysqldump: Got error: 1045: Access denied for user 'root'@'localhost' (using password: YES)`. The script used the `MYSQL_ROOT_PASSWORD` variable inside `shared-mysql`. That variable is only applied when the container is first created, so it no longer matches if root's password was changed afterwards. That is the likely cause, but it has not been confirmed on the server. The script now reads `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD` from the checkout's `.env` and dumps as the app's own `i2wt` user.

## Security/compatibility impact
- Permissions: the backup no longer needs MySQL root. It uses the `i2wt` user, which has privileges on the `i2wt` database only (ADR-21). `--no-tablespaces` means it doesn't need the global PROCESS privilege. The password is passed as `MYSQL_PWD` through `docker exec -e`, so it is not on any command line. The script must run as a user that can read `.env` (root, from cron).
- Migrations: none.
- Configuration (build or deploy steps): `git pull` on the server. No cron change.
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed directly to main as 6aebf3e. `bash -n` passed. The `.env` parsing was tested locally against a sample file with a quoted password containing `$`, `=`, spaces and a CRLF line ending. On 2026-11-30 Charl ran the script by hand on the live server after `git pull` and reported that it worked, with the files listed under `s3://i2w-taskboard/production/`. The cron schedule had not been set up at that point.

## Customer release note (draft)
No customer release note; this is an internal operations change.
