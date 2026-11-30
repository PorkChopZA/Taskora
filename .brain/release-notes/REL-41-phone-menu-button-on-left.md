# Release note draft: Menu button on the left on phones

- Created: 2026-11-30 20:47 Africa/Johannesburg
- Version/build: unversioned
- Release type: Patch
- Related PR/issue:
- Commit: b83f385 (branch main)

## User-visible change
- On phones (below the `md` breakpoint) the top bar's menu button is now on the left, and the page icon (for example a board's icon) sits at the right end of the bar. Charl asked for the two to swap places.
- Pages that show an avatar instead of an icon (Overview, Your account, the client list) keep the avatar on the left, just after the menu button.
- Desktop is unchanged.

## Security/compatibility impact
- Permissions: none.
- Migrations: none.
- Configuration (build or deploy steps): rebuild the images (new Tailwind classes).
- Browser storage: none.
- API clients or integrations: none.

## Validation
Checked in Chromium (Playwright, browser-check fixture) at 390px wide (mobile mode) and 1280px: the menu button is on the left and still opens the sidebar on phones, and the desktop header is as before. Views only; the feature tests were not re-run for this change.

## Customer release note (draft)
On phones, the menu button is now at the top left.
