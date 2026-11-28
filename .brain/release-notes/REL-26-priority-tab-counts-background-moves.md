# Release note draft: Card priority, tab counts and icons, and moves without reloading

- Created: 2026-11-28 21:19 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor (new feature; existing behaviour kept)
- Related PR/issue:
- Commit: 4a5b52c (branch main)

## User-visible change
- **Priority:** every card has a priority: Critical, High, Medium or Low. New and existing cards start at Medium. Change it in the card drawer's **Priority** box, above Assigned to; it saves straight away. On the board, in My tasks, the Overview and the calendar, Critical, High and Low cards show a pastel dot (red, yellow, grey) before the title, with the level in a tooltip. Medium cards aren't marked. Changes appear in the card's Logs.
- **Tab counts:** the drawer's Comments tab shows the number of comments, Checklist shows progress (such as 1/3) and Logs shows the number of entries. They update after changes saved in the background. Empty counts are hidden.
- **Edit tab icons:** the Edit tab shows a document icon when the card has a description and a calendar icon when it has a due date (red when overdue).
- **Moves without reloading:** moving a card from the drawer, by clicking a swimlane on the progress line or with Move to, no longer reloads the page. The card moves on the board and the counts update.

## Security/compatibility impact
- Permissions: changing priority needs `BoardPolicy::updateContents`, like other card changes.
- Migrations: `2026_11_28_190907_add_priority_to_cards_table` adds `cards.priority` (default `medium`). Run `php artisan migrate`.
- Configuration (build or deploy steps): run the migration and rebuild front-end assets (`npm run build`).
- Browser storage: none.
- API clients or integrations: new `PUT /{client}/boards/{board}/cards/{card}/priority` (JSON when asked). The card move endpoint's JSON answer now also has a `status` message.

## Validation
Committed directly on `main` and pushed to GitHub at Charl's request; no pull request or review. `php artisan test` (as `www-data`): 525 passed, 4 failed; the 4 (`tests/Feature/SanitizedHtmlTest.php` three, `tests/Feature/ConvertCardDescriptionsMigrationTest.php` one) are the known failures from the styling commit c4f0ad7. New tests: `tests/Feature/Client/CardPriorityControllerTest.php`, plus checks in `CardPanelBackgroundSaveTest` and `CardCommentControllerTest`. `tests/Browser/run.sh` passed all 65 steps and its screenshots were checked. The migration ran on the dev database. Priority approved by Charl (ADR-20); the rest was requested by Charl in the Claude Code session. Not deployed.

## Customer release note (draft)
**Priorities and a quicker card view**

Mark cards as Critical, High, Medium or Low. Critical, high and low cards get a coloured dot on the board, so the urgent ones stand out.

Card tabs now show how many comments and log entries there are and how far the checklist has got. Moving a card from its panel is instant.
