# Release note draft: Boards page shows cards not yet in the last swimlane

- Created: 2026-11-30 10:56 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor
- Related PR/issue:
- Commit: 105e10f (branch feature/card-followers)

## User-visible change
On the Boards page, each active board shows a count beside its name: how many active cards are not yet in its last swimlane (for example, not in Done). Hovering it, or a screen reader, gives the wording with that swimlane's name, such as "3 cards not in Done". Archived swimlanes and archived cards are not counted, and a board with one swimlane shows 0. Archived boards show no count.

## Security/compatibility impact
- Permissions: none; the Boards page is unchanged in who can see it.
- Migrations: none.
- Configuration (build or deploy steps): none. The front-end was not rebuilt; the count uses the existing chip component.
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed to feature/card-followers as 105e10f and fast-forward merged to main on 2026-11-30 (main at df82133); not deployed. Full suite (`php artisan test`) passed, 574 tests, before the commit. New test: `test_index_shows_how_many_cards_each_board_has_outside_its_last_swimlane` in `tests/Feature/Client/BoardControllerTest.php`. Not checked by hand in a browser.

## Customer release note (draft)
**See open work at a glance**

The Boards page now shows how many cards on each board are still in progress, that is, not yet in the board's final column.
