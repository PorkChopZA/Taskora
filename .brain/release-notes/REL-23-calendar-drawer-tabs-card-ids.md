# Release note draft: Calendar, a faster card drawer with tabs, and Card IDs

- Created: 2026-11-28 19:58 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor (new features; card addresses change but old links keep working)
- Related PR/issue:
- Commit: 9ea72cf (branch feature/board-administrators)

## User-visible change
- **Calendar** (sidebar): a month view of the cards assigned to you, each on its due date, in your own time zone with weeks starting on Monday. Previous, next and Today buttons; a board picker narrows it to one board; overdue cards are red; cards without a due date are listed below. Clicking a card opens it in the drawer. On phones it shows a list of days.
- **Card drawer saves in the background:** ticking a label saves it straight away (the Save labels button is gone). Adding, ticking, moving and removing checklist items no longer reload the page. The card on the board updates its labels and checklist count, and a half-written description or comment is kept.
- **Card drawer tabs:** Edit (Details for people who can't edit), Comments, Checklist and Logs. The people, labels and move controls stay beside the tabs.
- **Card IDs:** every card has an 8-digit Card ID, shown in the drawer's header. Clicking it copies it and shows a toast. Card addresses use it (for example `/acme/boards/…/cards/97348977`); older links with the long ID still work.
- **Archive card** has moved to the drawer's header, for board administrators.

## Security/compatibility impact
- Permissions: unchanged. Card addresses still require membership of the client, and cards are only found among that client's cards (ADR-5, ADR-18).
- Migrations: `2026_11_28_175026_add_number_to_cards_table` adds `cards.number` (unique) and numbers every existing card. Run `php artisan migrate`.
- Configuration (build or deploy steps): run the migration, rebuild front-end assets (`npm run build`) and run `php artisan queue:restart` (assignment emails now link by Card ID).
- Browser storage: none new.
- API clients or integrations: the label and checklist endpoints answer JSON (`{"status": …}`) when asked with `Accept: application/json`; otherwise they redirect as before. Card routes accept an 8-digit Card ID or a UUID.

## Validation
Committed on branch feature/board-administrators, not merged. `php artisan test`: 485 passed, 4 failed; the 4 (`tests/Feature/SanitizedHtmlTest.php` three, `tests/Feature/ConvertCardDescriptionsMigrationTest.php` one) also fail on CB/Styling-uptdates without these changes. New tests: `tests/Feature/Client/CalendarControllerTest.php`, `tests/Feature/Client/CardPanelBackgroundSaveTest.php`, `tests/Feature/Client/CardNumberTest.php`, `tests/Feature/CardNumbersMigrationTest.php`. `tests/Browser/run.sh` passed all 56 steps and its screenshots were checked. The Card ID migration ran on the dev database (7 cards numbered). Card IDs approved by Charl (ADR-18); the other changes were requested by Charl in the Claude Code session. Not deployed.

## Customer release note (draft)
**Calendar, Card IDs and a quicker card view**

See everything assigned to you on a new Calendar, by due date, and filter it by board.

Every card now has a short Card ID. Click it to copy it, and share it with your team. Ticking labels and checklist items now saves instantly, and cards have tabs for editing, comments, the checklist and the card's history.

Update 2026-11-28 20:12 Africa/Johannesburg: merged into `main` by fast-forward to ac8d26f and pushed to GitHub, at Charl's request. No pull request or review. On that commit `php artisan test` had 513 passed and 4 failed (`tests/Feature/SanitizedHtmlTest.php` three, `tests/Feature/ConvertCardDescriptionsMigrationTest.php` one); those 4 came in with the earlier styling commit c4f0ad7 and were not fixed before the merge.
