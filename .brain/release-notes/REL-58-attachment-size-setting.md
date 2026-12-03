# Release note draft: Attachment size limit as a setting

- Created: 2026-12-03 21:30 Africa/Johannesburg
- Version/build: unversioned
- Release type: Patch (no change with the default setting, apart from a clearer error)
- Related PR/issue:
- Commit: bdf300d (branch feature/upload-size-setting)

## User-visible change
- If an upload is refused by a proxy for being too large (HTTP 413), the card now says "That file is too large to upload." instead of "That change could not be saved. Reload the page and try again."
- With the default setting, the limit stays at 10 MB (ADR-36). If `UPLOADS_MAX_MB` is lowered, the Files tab says "up to N MB each", and larger files are refused before upload with a message naming them.

## Security/compatibility impact
- Permissions: none.
- Migrations: none.
- Configuration (build or deploy steps): new optional `.env` setting `UPLOADS_MAX_MB` (whole megabytes, 1 to 10, default 10). Only needed when a proxy in front allows less than 12 MB; the app and queue containers must be recreated to read it. `i2w-web` was set to `client_max_body_size 12m;` for `taskboard.i2w.co.za` (Charl, 2026-12-03), so production leaves it unset.
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed on branch feature/upload-size-setting and fast-forwarded into main on 2026-12-03 (main at 2134972). Pushed to origin on 2026-12-03; not deployed yet. Full suite passed locally: 805 tests. New test: `test_a_lower_limit_for_a_proxy_in_front_is_shown_and_enforced` in `tests/Feature/Client/CardAttachmentControllerTest.php`. The browser-side check and the 413 message were not tested in a browser.

## Customer release note (draft)
None needed (internal change; clearer message when a file is too large).
