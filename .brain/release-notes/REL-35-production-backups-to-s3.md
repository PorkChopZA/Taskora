# Release note draft: Production backups to S3

- Created: 2026-11-30 17:58 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor
- Related PR/issue:
- Commit: 7056937 (branch feature/s3-backups)

## User-visible change
No user-visible change. Adds `docker/production/backup.sh`, which backs up the live i2wT data to the S3 bucket `i2w-taskboard`. Each run dumps the `i2wt` database from `shared-mysql` and archives the `i2wt_storage` volume (`storage/app`), checks that both archives are complete, and uploads them to `s3://i2w-taskboard/production/YYYY/MM/DD/HHMM/` as `database.sql.gz` and `storage.tar.gz`. A lock file stops two runs overlapping. It is meant to run from cron on the live server twice a day (02:00 and 14:00 Africa/Johannesburg).

## Security/compatibility impact
- Permissions: the host needs AWS credentials (instance role or profile) that can write to the bucket. The script reads the MySQL root password from the `shared-mysql` container's environment and passes it with `MYSQL_PWD`, so it is not on a command line. Nothing secret is stored in the script.
- Migrations: none.
- Configuration (build or deploy steps): on the server, install the AWS CLI and add a cron entry in `/etc/cron.d/i2wt-backup`. Old backups are not deleted by the script; an S3 lifecycle rule should handle retention.
- Browser storage: none.
- API clients or integrations: Amazon S3.

## Validation
Committed to feature/s3-backups as 7056937 and fast-forward merged to main on 2026-11-30 (main at 504ace1); pushed, not deployed. `bash -n` passed. shellcheck was not available. The script has not been run against the live server or S3 yet, and the cron schedule has not been set up. No approval recorded.

## Customer release note (draft)
No customer release note; this is an internal operations change.
