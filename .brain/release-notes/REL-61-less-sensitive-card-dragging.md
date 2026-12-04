# Release note draft: Clicking a card opens it even if the mouse moves slightly

- Created: 2026-12-04 11:50 Africa/Johannesburg
- Version/build: unversioned
- Release type: Patch (a fix to how dragging starts on the board)
- Related PR/issue:
- Commit: 45b1c74 (branch feature/outside-comment-requests)

## User-visible change
On the board, a click on a card opens it even when the mouse moves a few pixels during the click. Before, moving even 1 pixel started a drag and the card didn't open. A drag now starts once the mouse has moved 8 pixels with the button held down. Dragging cards and swimlanes otherwise works as before. Phones are unchanged (they already wait 150 ms before a drag starts).

## Security/compatibility impact
- Permissions: none.
- Migrations: none.
- Configuration (build or deploy steps): front-end assets must be rebuilt (the image build does this).
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed on branch feature/outside-comment-requests as 45b1c74 and fast-forwarded into main on 2026-12-04 (main at ec63feb). Pushed to origin on 2026-12-04. In Chromium (Playwright, `tests/Browser/run.sh`) against throwaway fixture data: the new step "a click with a slight wobble opens the card, not a drag" failed with the old setting and passed with the new one, and all 68 steps passed with the fix. Not deployed yet.

## Customer release note (draft)
**Opening cards is more reliable**
Clicking a card on your board now opens it every time, even if your mouse moves slightly while you click. Dragging cards works as before.
