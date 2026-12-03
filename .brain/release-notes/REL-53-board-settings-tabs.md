# Release note draft: Board settings in tabs

- Created: 2026-12-03 10:56 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor
- Related PR/issue:
- Commit: 0ff69d6 (branch feature/board-settings-tabs)

## User-visible change
- The board settings page shows its sections as tabs: Board details, Board administrators, Board access and Labels. It opens on Board details.
- The Labels tab is shown only to people who can manage labels, the same people who saw the Labels section before.
- After a change, the page opens on the tab that was being used. For example, adding a label returns to Labels, and the card drawer's "Manage labels" link opens it too.
- A form sent back with an error opens its own tab, so the message is visible.

## Security/compatibility impact
- Permissions: none changed.
- Migrations: none.
- Configuration (build or deploy steps): rebuild the front-end assets (part of the image build).
- Browser storage: none.
- API clients or integrations: none.
- The shared tab components `resources/views/components/tabs.blade.php` and `tab-panel.blade.php` take an optional `selected` tab (default the first). The card drawer's tabs are unchanged.

## Validation
Committed on branch feature/board-settings-tabs and fast-forwarded into main on 2026-12-03 (main at 02b0a74). Pushed to origin on 2026-12-03; not deployed yet. Full suite passed locally: 752 tests. New cases in `tests/Feature/Client/BoardControllerTest.php` cover the tabs and their order, and the error case for labels, access and administrators. `tests/Feature/Client/BoardMemberControllerTest.php` now expects the new section order.

On 2026-12-03 the page was checked in Chromium (Playwright) against throwaway `i2wt:browser-fixture` data, at desktop and phone widths:
- Clicking each tab showed only its section, and the arrow keys moved between tabs.
- Adding a label returned to the Labels tab.
- There were no page errors.

The longer tab names break onto two lines at phone width, and "Board administrators" also does at desktop width. The fixture data was deleted afterwards.

## Customer release note (draft)
**Tidier board settings**
Board settings are now split into tabs (details, administrators, access and labels), so each one is easier to find.
