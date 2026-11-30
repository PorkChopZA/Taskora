# Knowledge: In migration tests on SQLite, altering a table with a foreign key can cascade-delete its children

- Date/time: 2026-11-30 21:23 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Validation status: Tested

## Context
Feature tests run on SQLite (`phpunit.xml`) inside `RefreshDatabase`'s transaction; local development and the live server use MySQL. Migration tests (for example `CardFollowersMigrationTest`) roll a migration back with `down()`, create data, and run `up()` again to check a backfill.

## Finding
For ADR-29's migration (`boards.done_swimlane_id`, a foreign key to `swimlanes`), both `down()` (`dropConstrainedForeignId`) and `up()` (`foreignUuid()->constrained()`) made SQLite rebuild the `boards` table. SQLite can't turn foreign keys off inside a transaction, so dropping the old `boards` table during the rebuild cascaded to `swimlanes` (`board_id` is `cascadeOnDelete`): every swimlane created before the call was gone, and the backfill had nothing to work on. MySQL adds and drops the column in place, so real migrations are not affected.

## Resolution or guidance
- When a migration adds or drops a foreign-key column on a table that other tables cascade from, don't test its data step through `down()`/`up()` with existing rows. Put the data step in a public method on the migration (here `backfill()`) and call that in the test; check `down()`/`up()` separately on an empty table.
- A migration test that suddenly finds no child rows after `up()` or `down()` is probably hitting this.

## Applicability and limitations
SQLite in tests only. Seen on 2026-11-30 with the Laravel version in `composer.lock` at that date.

## References
`database/migrations/2026_11_30_192021_add_done_swimlane_id_to_boards_table.php`, `tests/Feature/BoardDoneSwimlaneMigrationTest.php`, ADR-29.
