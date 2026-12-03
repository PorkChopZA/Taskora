# Knowledge: A lifecycle rule on production/ in i2w-taskboard would also delete card attachments

- Date/time: 2026-12-03 14:49 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Validation status: Observed

## Context
Planning card attachments (ADR-36), which store files at `s3://i2w-taskboard/production/uploads/...`.

## Finding
- The backups (REL-35) are written to `s3://i2w-taskboard/production/YYYY/MM/DD/HHMM/`.
- The server guide (section 17.4, before this change) told the reader to add a lifecycle rule that expires everything under the `production/` prefix after, for example, 30 days.
- S3 lifecycle filters match by prefix and can't exclude a sub-prefix. A rule on `production/` would quietly delete every attachment 30 days after it was uploaded.

## Resolution or guidance
Expire backups with the prefix `production/20`. Every backup path starts with the year, and `production/uploads/` doesn't match. The guide now says so (sections 17.4 and 21). Before attachments go live, check the bucket's existing lifecycle rules (`aws s3api get-bucket-lifecycle-configuration --bucket i2w-taskboard`) and narrow any rule on `production/`.

## Applicability and limitations
Whether a rule on `production/` exists on the live bucket was not checked; the AWS account wasn't available in the session. `production/20` stops matching in the year 2100.

## References
- REL-35, ADR-36
- `docs/Installation_on_server.md` sections 17.4 and 21
