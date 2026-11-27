# Release note draft: Real data on each client's home page (Phase 6)

- Created: 2026-11-27 20:14 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor (the sample dashboard is replaced with real data)
- Related PR/issue:
- Commit: da43e8b (branch feature/phase-6-real-dashboard)

## User-visible change
Each client's home page (Overview) now shows real information instead of sample data:
- **Needs attention**: overdue cards, cards due in the next 7 days, and cards you added, each linking to the card.
- **At a glance**: how many cards are on how many boards, how many are overdue, and a small chart of cards per board.
- **Recently updated**: the cards changed most recently, including moves, with how long ago.
- **Boards**: every active board with its number of cards.
- **Team**: the people in the client, administrators first, with the number of open invitations. Administrators get a **Manage** link.
- A client with no boards gets a **Start with a board** prompt.

Archived cards, cards in archived swimlanes and cards on archived boards are not counted. Overdue and due dates use the UTC date for now.

## Security/compatibility impact
- Permissions: unchanged. The page is for the client's members (and platform administrators) and shows only that client's data.
- Migrations: none.
- Configuration (build or deploy steps): rebuild front-end assets.
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed on branch `feature/phase-6-real-dashboard` (from `feature/phase-5-drag-and-drop`). Not pushed, merged or deployed.
`php artisan test`: 247 passed (694 assertions), including which cards count as overdue, due this week and added by me; that archived cards, swimlanes and boards and other clients' cards are left out; card counts per board; the team list; and the empty states. Pint passed.
Against the running app on PostgreSQL: Acme Design's home showed 4 cards on 4 boards, 1 overdue ("Write brief", due 25 Nov), the recently updated cards and the team; Karoo Hardware (no boards, no members) showed the empty states to the platform administrator. Screenshots matched the theme. One error was logged at 18:12:58 UTC ("Undefined variable $completed"): a page loaded in the minute between the new controller and the new view being written; later requests returned 200.
Plan wording changed: "my cards due soon" became due soon across the client plus "Added by me", and "recently moved" became "recently updated", because cards have no assignees and moves aren't logged yet (plan Phase 6).
Not reviewed in a PR.
Update 2026-11-27 20:15 Africa/Johannesburg: merged into `main` by fast-forward to 4753dda and pushed to GitHub, at Charl's request. No pull request or review. The full suite passed (247 tests) on that commit before the merge.

## Customer release note (draft)
**Your overview, for real**

Each organisation's Overview now shows what needs attention: overdue cards, cards due this week and the cards you added. You can also see recent changes, every board with its card count, and who's on the team.
