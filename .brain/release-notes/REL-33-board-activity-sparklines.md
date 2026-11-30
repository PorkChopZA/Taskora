# Release note draft: Activity sparkline on each board

- Created: 2026-11-30 11:27 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor
- Related PR/issue:
- Commit: 2fef46f (branch feature/board-activity-sparklines)

## User-visible change
On the Boards page, each active board shows a small line of its activity over the last 30 days: every change logged on its cards (added, moved, edited, commented, labels, checklist, priority, assignees, archived and restored), counted per day in the viewer's time zone. The total ("98 changes") is shown above it, the latest day is marked with a dot, and hovering a day shows its count and date. Screen readers get a table of all 30 days. There are no filters.

## Security/compatibility impact
- Permissions: none; the Boards page is unchanged in who can see it.
- Migrations: `2026_11_30_120000_add_board_created_at_index_to_card_activities_table` adds an index on `card_activities (board_id, created_at)`. Run `php artisan migrate --force` on deploy.
- Configuration (build or deploy steps): the front-end must be rebuilt (new Tailwind classes such as `group/point`); the production image build does this.
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed to feature/board-activity-sparklines as 2fef46f and fast-forward merged to main on 2026-11-30 (main at 2385c78); not pushed or deployed. Full suite (`php artisan test`) passed, 575 tests, before the commit. New test: `test_index_shows_each_boards_activity_over_the_last_30_days_by_local_day` in `tests/Feature/Client/BoardControllerTest.php`. Checked in Chromium (Playwright) on throwaway fixture data at 1440px and 390px wide: no horizontal scroll, no JavaScript errors, and one tooltip per hovered day after the fix in KN-16. The migration ran on the development database.

## Customer release note (draft)
**See how busy each board is**

Every board on the Boards page now shows a small chart of its activity over the last 30 days. Hover over a day to see how many changes were made.
