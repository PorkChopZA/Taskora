# Release note draft: "Add a swimlane" collapsed until double-clicked

- Created: 2026-12-03 13:17 Africa/Johannesburg
- Version/build: unversioned
- Release type: Patch (a small change to how an existing form is shown)
- Related PR/issue:
- Commit: 3a650db (branch feature/collapsed-add-swimlane)

## User-visible change
- On a board, "Add a swimlane" is now a narrow strip at the end of the swimlanes, styled like a collapsed swimlane, with a + and the words running down it.
- Double-clicking the strip, or clicking its + button, opens the form with the cursor in the name field.
- Double-clicking the form's header, or pressing Escape in the name field, collapses it again.
- After a swimlane is added, the page reloads with the strip collapsed.
- If the name is refused (empty or too long), the form opens with the error and the name that was typed. Errors from renaming an existing swimlane don't open it.
- Unlike collapsed swimlanes, the strip doesn't remember being open: every page load starts collapsed.

## Security/compatibility impact
- Permissions: none changed (only board administrators see the form, as before).
- Migrations: none.
- Configuration (build or deploy steps): rebuild the front-end assets (part of the image build).
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed on branch feature/collapsed-add-swimlane and fast-forwarded into main on 2026-12-03 (main at ab0e7fb). Pushed to origin on 2026-12-03; not deployed yet. Full suite passed locally: 767 tests. A new case in `tests/Feature/Client/SwimlaneControllerTest.php` covers the collapsed default and the form opening after a refused name.

On 2026-12-03 the board was checked in Chromium (Playwright) against throwaway `i2wt:browser-fixture` data:
- The strip starts collapsed, 48px wide like a collapsed swimlane, with the form hidden.
- Double-click, the + button, double-clicking the header and Escape open and close it, and opening puts the cursor in the name field.
- Adding a swimlane worked, and the strip was collapsed again afterwards.
- There were no page errors.

The fixture data was deleted afterwards.

## Customer release note (draft)
**A tidier board edge**
The "Add a swimlane" form now stays folded away at the end of your board. Double-click it when you want to add a swimlane.
