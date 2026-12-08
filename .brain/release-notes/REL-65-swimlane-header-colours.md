# Release note draft: Swimlane headers can have a colour

- Created: 2026-12-08 19:52 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor (new option; boards look the same until someone picks a colour)
- Related PR/issue:
- Commit: 8c87d48 (branch main)

## User-visible change
Board settings has a new **Swimlanes** tab, after Labels. It lists the board's active swimlanes, each with a colour picker: Default plus the eight label colours. **Save colours** saves them all. On the board, a coloured swimlane's header gets a pale tint with darker text (the label chip style), also when the swimlane is collapsed. Swimlanes on Default look as before.

## Security/compatibility impact
- Permissions: only board administrators on unarchived boards (BoardPolicy::manageStructure, ADR-17). Archived swimlanes and swimlanes of other boards sent in the form are ignored.
- Migrations: `2026_12_08_174949_add_colour_to_swimlanes_table` adds nullable `swimlanes.colour`.
- Configuration (build or deploy steps): run migrations and rebuild frontend assets (new Tailwind classes).
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed directly on `main` as 8c87d48 and pushed to origin on 2026-12-08 at Charl's request; no pull request or review. Full suite passed locally before the commit: 891 tests, including the new `tests/Feature/Client/SwimlaneColourControllerTest.php` and updated tab tests in `tests/Feature/Client/BoardControllerTest.php` and the route list in `tests/Feature/SetCurrentClientTest.php`. Not checked in a real browser. Not deployed yet.

## Customer release note (draft)
**Colour your swimlanes**
Board administrators can now give each swimlane header its own colour in Board settings, under Swimlanes, so the stages of your board are easier to tell apart at a glance.
