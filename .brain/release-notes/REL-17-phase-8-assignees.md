# Release note draft: Assignees and My tasks (Phase 8)

- Created: 2026-11-27 20:46 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor (new features)
- Related PR/issue:
- Commit: 905a23c (branch feature/phase-8-assignees)

## User-visible change
- **Assign people to cards.** Open a card and use **Assigned to** to add or remove people. A card can have several assignees, and only people in the same organisation can be assigned. Cards on the board show their assignees' initials.
- **My tasks** in the sidebar now works: every card assigned to you in this organisation, grouped into Overdue, Due this week, Later and No due date (in your own time zone).
- The Overview's **Needs attention** starts with an **Assigned to me** tab.
- **Email when assigned**: when someone else assigns you, you get an email with the card, board, swimlane, due date and a link. Assigning yourself or unassigning sends nothing.
- When someone leaves or is removed from an organisation, they're unassigned from its cards.

## Security/compatibility impact
- Permissions: any member can assign and unassign anyone in the same client (plan Q3). Assigning a person from another client is refused. Archived boards and archived cards can't be changed.
- Migrations: new `card_assignees` table. Run `php artisan migrate`. Run on the local `taskora_dev` on 2026-11-27.
- Configuration (build or deploy steps): rebuild front-end assets. A **queue worker** must run for the email to be sent: `docker-compose.yml` has a new `queue` service (`docker compose up -d queue`). After PHP changes, run `php artisan queue:restart`. Production needs its own worker.
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed on branch `feature/phase-8-assignees` (from `feature/phase-7-accounts`). Not pushed, merged or deployed.
`php artisan test`: 303 passed (876 assertions), 25 of them new: assigning and unassigning, the email only for someone assigned by another person, refusing non-members and other clients' users, no duplicates, archived boards and cards, the card panel and board, My tasks grouping and filtering (including time zones), Assigned to me on the Overview, unassigning on membership removal in that client only, and the email's content. Pint passed.
Against the running app with throwaway fixture accounts (deleted afterwards): a fixture admin invited a second account, which accepted through Mailpit; assigning the second account queued the email, the `queue` worker sent it in 130 ms, and it arrived in Mailpit; assigning yourself sent nothing; the second account's My tasks listed the card. `tests/Browser/run.sh` passed all 13 checks after the board changes.
The email wording was changed after the real email read "the Browser check board board"; the new template lists Board, Swimlane and Due on separate lines. Once, the edited template rendered stale until `php artisan view:clear` (KN-9).
Not reviewed in a PR.
Update 2026-11-27 21:01 Africa/Johannesburg: merged into `main` by fast-forward to 9912bc7 and pushed to GitHub, at Charl's request. No pull request or review. The full suite passed (367 tests) on that commit before the merge.

## Customer release note (draft)
**Assign cards and see your tasks**

Open any card to assign it to one or more teammates. Everything assigned to you is collected under My tasks, sorted by when it's due, and you'll get an email when someone hands you a card.
