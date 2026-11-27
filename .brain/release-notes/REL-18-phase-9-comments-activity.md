# Release note draft: Comments and card history (Phase 9)

- Created: 2026-11-27 20:52 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor (new features)
- Related PR/issue:
- Commit: e83f2c6 (branch feature/phase-9-comments-activity)

## User-visible change
- **Comments on cards**: open a card and use **Add a comment**. Comments are plain text (line breaks kept). You can edit your own comments (they're marked "edited") and delete them; administrators can delete any comment.
- **Card history**: the card panel's **Activity** section lists, newest first, who added the card, moved it between swimlanes, renamed it, changed its description or due date, assigned or unassigned people, and archived or restored it, together with the comments.
- **Recently moved** on the Overview now shows real moves between swimlanes ("To do → Doing"), who made them and when.

## Security/compatibility impact
- Permissions: any member can comment on cards in their client. Only the author edits a comment; the author, client administrators and platform administrators delete it. Archived boards and cards take no comments. A comment from another card in the URL gives 404.
- Migrations: new `card_comments` and `card_activities` tables. Run `php artisan migrate`. Run on the local `taskora_dev` on 2026-11-27. History starts now; earlier changes have no entries.
- Configuration (build or deploy steps): rebuild front-end assets.
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed on branch `feature/phase-9-comments-activity` (from `feature/phase-8-assignees`). Not pushed, merged or deployed.
`php artisan test`: 328 passed (955 assertions), 25 of them new: one entry per card action with the right details, no entry for unchanged saves or reorders within a swimlane, the log refusing updates and deletes, comment rules (who edits, who deletes), plain-text escaping, timeline order, Recently moved, and the comment routes in the tenant isolation test. Pint passed.
Against the running app on PostgreSQL with throwaway fixture data (deleted afterwards, which also removed its history and comments): a comment containing `<script>` showed as text, never as HTML; a drag-and-drop move, a rename and a due date each wrote one entry with the expected data; the card panel and the Overview showed them. `tests/Browser/run.sh` passed all 13 checks.
Behaviour chosen during the build (recorded in the plan): reorders within a swimlane are not logged, only moves between swimlanes; removing someone from a client unassigns them without card entries.
Not reviewed in a PR.
Update 2026-11-27 21:01 Africa/Johannesburg: merged into `main` by fast-forward to 9912bc7 and pushed to GitHub, at Charl's request. No pull request or review. The full suite passed (367 tests) on that commit before the merge.

## Customer release note (draft)
**Comments and card history**

Discuss work right on the card: add comments, edit your own, and see what changed. Each card now keeps a history of moves, renames, due dates and assignments, and your Overview shows which cards moved recently.
