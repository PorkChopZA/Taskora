# Release note draft: Labels and checklists (Phase 10)

- Created: 2026-11-27 20:59 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor (new features, plus a form fix)
- Related PR/issue:
- Commit: fbdef6c (branch feature/phase-10-labels-checklists)

## User-visible change
- **Labels**: each board has its own labels, in eight colours. Manage them on the board's **Settings** page (the button was called Rename): add, rename, change colour, or delete (which takes the label off every card). On a card, tick the labels you want and **Save labels**. Labels show as coloured chips on the card.
- **Checklists**: each card has a checklist. Add items, tick and untick them, move them up or down, and remove them. A progress bar shows how many are done, and the card on the board shows the count, such as 1/3 (green when everything is done).
- The card's Activity lists labels added or removed and checklist items added, ticked, unticked or removed.
- **Fix**: on a page with two forms, a rejected entry in one form no longer appears in the other. Before this, a duplicate label name could appear in the board's Name field, and saving the board would have renamed it.

## Security/compatibility impact
- Permissions: any member of the client can manage a board's labels and its cards' labels and checklists. A card can only use labels from its own board; labels and checklist items from elsewhere in the URL give 404. Archived boards and cards are read-only.
- Migrations: new `labels`, `card_label` and `checklist_items` tables. Run `php artisan migrate`. Run on the local `taskora_dev` on 2026-11-27.
- Configuration (build or deploy steps): rebuild front-end assets (the label colour classes are generated from `app/Enums/LabelColour.php`; checked present in the built CSS).
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed on branch `feature/phase-10-labels-checklists` (from `feature/phase-9-comments-activity`). Not pushed, merged or deployed.
`php artisan test`: 367 passed (1,077 assertions), 39 of them new: labels per board with unique names regardless of capitals and only the eight colours, deleting a label removes it from cards, card labels only from the card's own board with each change recorded, checklist add, tick, untick, remove and move up or down (with no change past either end and reorders not recorded), progress on the board and panel, the new routes in the tenant isolation test, and a regression test for the form fix. Pint passed.
Against the running app on PostgreSQL with throwaway fixture data (deleted afterwards; no labels or checklist items left over): three labels in three colours, a duplicate refused, two labels on a card, three checklist items, one ticked, one moved up; the board showed the chips and 1/3, and the activity showed each change once. A screenshot of the Settings page found the form leak above; it was fixed and covered by a test before committing. `tests/Browser/run.sh` passed all 13 checks.
Not reviewed in a PR.
Update 2026-11-27 21:01 Africa/Johannesburg: merged into `main` by fast-forward to 9912bc7 and pushed to GitHub, at Charl's request. No pull request or review. The full suite passed (367 tests) on that commit before the merge.

## Customer release note (draft)
**Labels and checklists**

Tag cards with colour labels to see at a glance what's urgent, what's design and what's copy. Break bigger cards into a checklist and tick steps off as you go; the card shows how far along it is.
