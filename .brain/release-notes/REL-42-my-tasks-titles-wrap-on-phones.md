# Release note draft: Long card titles wrap in lists, and My tasks fits on phones

- Created: 2026-11-30 21:05 Africa/Johannesburg
- Version/build: unversioned
- Release type: Patch
- Related PR/issue:
- Commit: 8f0dadb (branch main)

## User-visible change
- On phones, My tasks no longer scrolls sideways when a card has a long title.
- Card titles in the Overview, My tasks and calendar lists wrap onto several lines instead of being cut off with "…". The board and swimlane line under each title wraps too.

## Security/compatibility impact
- Permissions: none.
- Migrations: none.
- Configuration (build or deploy steps): rebuild the images (new Tailwind classes).
- Browser storage: none.
- API clients or integrations: none.

## Validation
Cause: the My tasks grid had no column template below `md`, so its single implicit column grew to the full one-line width of a truncated title. `grid-cols-1` (minmax(0, 1fr)) keeps it to the screen width.
Feature tests passed (586). The browser check (67 checks) passed, including the Overview, which uses the same list item, with no JavaScript errors. My tasks itself was not checked in a browser with long titles: that check was stopped before it ran.

## Customer release note (draft)
Long card titles now wrap in your task lists, and My tasks fits properly on phones.
