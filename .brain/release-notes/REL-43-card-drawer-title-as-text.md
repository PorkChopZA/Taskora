# Release note draft: The card drawer shows the title as text until it is clicked

- Created: 2026-11-30 21:05 Africa/Johannesburg
- Version/build: unversioned
- Release type: Patch
- Related PR/issue:
- Commit: c9fcbe8 (branch main)

## User-visible change
- In the card drawer's Edit tab, the title shows as text that wraps when it is long. Clicking it shows the title's text box, focused; **Save card** saves as before.
- If a title is rejected (for example, empty), its text box stays open with the error.
- Opening the drawer now puts the focus on the drawer itself instead of the title box.
- Without JavaScript the text box shows as before.

## Security/compatibility impact
- Permissions: none.
- Migrations: none.
- Configuration (build or deploy steps): rebuild the images (JavaScript and CSS changed).
- Browser storage: none.
- API clients or integrations: none.

## Validation
Feature tests passed (586). Browser check `tests/Browser/run.sh` passed all 67 checks, including two new ones (the title shows as text; clicking it shows a focused text box) and two updated ones that expected the text box straight away. The check "board administrators get Archive card in the drawer's header" was already failing before this change, because the header's `h-nav` class became `sm:h-nav` (REL-34); it now finds the header by `data-card-panel-header`.

## Customer release note (draft)
Card titles in the card window now read as plain text; click the title when you want to change it.
