# Release note draft: Boards get an icon and a colour

- Created: 2026-11-30 19:45 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor
- Related PR/issue:
- Commit: a7922b1 (branch main)

## User-visible change
- Board settings (Board details) has an **Icon** picker with 27 outline icons and an **Icon colour** picker with the eight label colours plus Default (the brand colour). Both save with **Save changes**.
- The chosen icon and colour show on the board's page heading, its settings page heading, the Boards list and the Overview's Boards card.
- Existing and new boards start with the folder icon in the brand colour, so nothing changes until someone picks something else.

## Security/compatibility impact
- Permissions: only people who can change board settings (BoardPolicy::update, ADR-17) can set these.
- Migrations: `2026_11_30_165311_add_icon_and_colour_to_boards_table` adds `boards.icon` (default `folder`) and `boards.colour` (nullable).
- Configuration (build or deploy steps): run migrations and rebuild frontend assets (new Tailwind classes).
- Browser storage: none.
- API clients or integrations: none.

## Validation
Full suite passed locally (579 tests at the time) with three new tests in `tests/Feature/Client/BoardControllerTest.php` (choosing an icon and colour, an empty colour returning to the brand colour, values outside the fixed sets rejected). Not checked in a browser.

## Customer release note (draft)
You can now give each board its own icon and colour in Board settings, so boards are easier to tell apart.
