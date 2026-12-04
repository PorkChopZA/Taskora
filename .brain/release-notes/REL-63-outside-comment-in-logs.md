# Release note draft: Outside comment responses show in the card's Logs

- Created: 2026-12-04 18:17 Africa/Johannesburg
- Version/build: unversioned
- Release type: Patch (a fix to the outside comment requests feature)
- Related PR/issue:
- Commit: 5dce89c (branch fix/outside-comment-in-logs)

## User-visible change
When someone outside the team responds to a comment request, the card's **Logs** tab now lists it, for example "supplier@example.com commented through an outside comment request". Before, the response showed only in the Comments tab. Members' own comments still show only in the Comments tab.

## Security/compatibility impact
- Permissions: none.
- Migrations: none. New outside responses store the recipient's email with the log entry; responses recorded before this change are not listed in Logs (none were made on the live site, which didn't have the feature yet).
- Configuration (build or deploy steps): none.
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed on branch fix/outside-comment-in-logs as 5dce89c and fast-forwarded into main on 2026-12-04 (main at f6b5186). Pushed to origin on 2026-12-04. Full suite passed locally: 882 tests, including the new `test_the_response_shows_in_the_card_logs_under_the_recipients_email` in `tests/Feature/CommentRequestPageControllerTest.php`. Not checked in a real browser. Not deployed yet.

## Customer release note (draft)
**Outside responses in your card's history**
When someone outside your team answers a comment request, their response now also appears in the card's Logs, so the full history is in one place.
