# Release note draft: Filter the cards on a board

- Created: 2026-12-01 22:02 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor
- Related PR/issue:
- Commit: cd89754 (branch main)

## User-visible change
- The board page has a filter bar above the swimlanes: a text box (matches the card title, or its number with or without #), and selects for **Priority**, **Assigned to** (Anyone, Nobody assigned, or a member) and **Label** (shown only when the board has labels). Filters combine.
- Cards that don't match are hidden. Each swimlane's count shows the matching cards, a "Showing N of M cards." line appears, and **Clear filters** shows everything again.
- With JavaScript the board filters as you type or choose, and the address bar keeps the filters (`?search=`, `?priority=`, `?assignee=`, `?label=`), so a reload or a shared link shows the same cards. Without JavaScript, the **Filter** button reloads the page with them.
- Hidden cards can't be dragged; dragging a visible card still saves its order among all the cards. A card edited in the drawer so that it no longer matches is hidden straight away.
- Adding a card reloads the board without the filters.

## Security/compatibility impact
- Permissions: none changed; filters only narrow what the board already shows.
- Migrations: none.
- Configuration (build or deploy steps): rebuild the front-end assets (`npm run build`, part of the image build).
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed on main. Full feature suite passed locally (594 tests). New tests in `tests/Feature/Client/BoardControllerTest.php`: the filters hide the right cards and the counts and summary follow, and values that don't belong to the board (unknown priority, another client's label, a non-member, an array) are ignored. The assets were built; the user checked the filter bar in a browser and reported the search icon placement, which was fixed by rebuilding the assets. The live filtering itself was not checked in a browser by Claude.

## Customer release note (draft)
**Filter your board.** Type in the filter box, or pick a priority, a person or a label, to show only the cards you need. The filters stay in the page address, so you can share a filtered board.
