# Release note draft: Board administrators, and boards created by client administrators only

- Created: 2026-11-28 16:38 Africa/Johannesburg
- Version/build: unversioned
- Release type: Major (members lose rights they had: creating boards and changing board structure)
- Related PR/issue:
- Commit: 90f267f (branch feature/board-administrators)

## User-visible change
- Only a client's administrators (and platform administrators) can create boards. Other members no longer see the New board form.
- Each board has administrators: the client's administrators, plus the members listed on the board. The person who creates a board is listed automatically.
- Client administrators choose a board's other administrators in the new **Board administrators** section of the board's **Settings** page. Board administrators can see the list but not change it.
- Only board administrators can add, rename, reorder (including by dragging), archive and restore swimlanes; change the board's name and description; create, rename, recolour and delete labels; archive and restore cards; and archive and restore the board. Other members don't see these controls, and the server refuses them (403).
- Every member can still see every board, and add, edit and move cards, assign people, comment, tick labels on a card and use checklists.
- Someone removed from a client stops administering its boards.

## Security/compatibility impact
- Permissions: new `BoardPolicy` abilities `manageStructure` and `manageAdmins`. `create` now needs a client administrator. `update`, `archive` and `restore` now need a board administrator; the board's creator no longer has rights just for being its creator.
- Migrations: `2026_11_28_143007_create_board_admins_table` adds `board_admins` and lists each existing board's creator when they are still a member of its client. Run `php artisan migrate`.
- Configuration (build or deploy steps): run the migration, and `php artisan queue:restart`. No front-end rebuild needed (no JavaScript changed; Blade views only).
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed on branch feature/board-administrators, not merged. `php artisan test`: 452 passed, 4 failed. The 4 failures (`tests/Feature/SanitizedHtmlTest.php` three, `tests/Feature/ConvertCardDescriptionsMigrationTest.php` one) also fail on CB/Styling-uptdates without this change. New tests: `tests/Feature/Client/BoardAdminControllerTest.php`, `tests/Feature/BoardAdminsMigrationTest.php`. `tests/Browser/run.sh` passed all checks; its fixture user is a client administrator, so the plain-member view was checked by feature tests only, not in a real browser. The migration ran on the dev database and listed the creator on both existing boards. Approved by Charl (ADR-17). Not deployed.

## Customer release note (draft)
**Board administrators**

Your organisation's administrators now create boards and choose who runs each one. Board administrators look after a board's columns, labels and settings, and archive cards. Everyone else carries on adding, editing and moving cards, assigning people, commenting and ticking off checklists.

Update 2026-11-28 20:12 Africa/Johannesburg: merged into `main` by fast-forward to ac8d26f and pushed to GitHub, at Charl's request. No pull request or review. On that commit `php artisan test` had 513 passed and 4 failed (`tests/Feature/SanitizedHtmlTest.php` three, `tests/Feature/ConvertCardDescriptionsMigrationTest.php` one); those 4 came in with the earlier styling commit c4f0ad7 and were not fixed before the merge.
