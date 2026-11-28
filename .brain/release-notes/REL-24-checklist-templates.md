# Release note draft: Checklist templates

- Created: 2026-11-28 20:12 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor (new feature; existing behaviour unchanged)
- Related PR/issue:
- Commit: 0f16d08 (branch feature/board-administrators)

## User-visible change
- Client administrators get a **Checklist templates** page in the sidebar. A template has a name (unique in the client) and 1 to 50 items, typed one per line. Templates can be edited and deleted.
- In a card's **Checklist** tab, **Add from template** lists the client's templates with their item counts. Typing in the search box narrows the list. **Add** copies the template's items to the end of the card's checklist without reloading the page, and the card's Logs record it.
- Templates are copied, not linked: changing or deleting a template doesn't change cards that already used it.

## Security/compatibility impact
- Permissions: new gate `manage-checklist-templates` (client administrators and platform administrators). Adding a template to a card needs `BoardPolicy::updateContents`. Another client's template answers 404.
- Migrations: `2026_11_28_180306_create_checklist_templates_table`, `2026_11_28_180307_create_checklist_template_items_table`. Run `php artisan migrate`.
- Configuration (build or deploy steps): run the migrations and rebuild front-end assets (`npm run build`).
- Browser storage: none.
- API clients or integrations: `POST /{client}/boards/{board}/cards/{card}/checklist-template` answers JSON when asked with `Accept: application/json`.

## Validation
Committed on branch feature/board-administrators. `php artisan test`: 513 passed, 4 failed; the 4 (`tests/Feature/SanitizedHtmlTest.php` three, `tests/Feature/ConvertCardDescriptionsMigrationTest.php` one) also fail on CB/Styling-uptdates without these changes. New tests: `tests/Feature/Client/ChecklistTemplateControllerTest.php`, `tests/Feature/Client/CardChecklistTemplateControllerTest.php`. `tests/Browser/run.sh` passed all 60 steps and its screenshots were checked. The migrations ran on the dev database. Approved by Charl (ADR-19). Not deployed.

## Customer release note (draft)
**Checklist templates**

Administrators can now save checklists your team uses again and again, such as onboarding or release steps. On any card, open the Checklist tab, search for a template and add all its steps in one click.

Update 2026-11-28 20:12 Africa/Johannesburg: merged into `main` by fast-forward to ac8d26f and pushed to GitHub, at Charl's request. No pull request or review. On that commit `php artisan test` had 513 passed and 4 failed (`tests/Feature/SanitizedHtmlTest.php` three, `tests/Feature/ConvertCardDescriptionsMigrationTest.php` one); those 4 came in with the earlier styling commit c4f0ad7 and were not fixed before the merge.
