# Knowledge: Escape clears a type=search box in Chrome without the filter seeing it

- Date/time: 2026-11-28 19:22 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Validation status: Tested

## Context
The archived cards drawer (`resources/views/client/boards/archived-cards.blade.php`) filters its list on the search box's `input` event, and Escape closes the drawer. Checked in Chromium through Playwright (`tests/Browser/run.sh`).

## Finding
After typing a search that matched nothing and pressing Escape, the box was empty but every card stayed hidden. Chrome cleared the `type="search"` box on Escape, and the `input` handler didn't re-filter. Reopening the drawer showed an empty search over an empty list.

## Resolution or guidance
Listen for the `search` event as well as `input`, and re-apply the filter from the box's current value whenever the drawer opens (`filterArchivedCards()` in `resources/js/app.js`).

## Applicability and limitations
Any filter driven by a `type="search"` input. Seen in Chromium; other browsers weren't checked.

## References
`resources/js/app.js`, check "reopening the drawer lists every archived card matching what is in the search box" in `tests/Browser/drag_and_drop.py`.
