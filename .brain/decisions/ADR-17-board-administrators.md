# ADR: Board administrators, and board creation for client administrators only

- Created: 2026-11-28 16:26 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted; partly superseded by ADR-30 (who can see and work on a board)
- Supersedes: None

## Context
Today every member of a client can create boards and change everything on them: board settings, swimlanes, labels and cards (`app/Policies/BoardPolicy.php`, plan v0.1 Q3). Only archiving a board is limited, to its creator, the client's administrators and platform administrators. Roles exist only per client (`App\Enums\Role`: `Admin`, `Member`, ADR-6), and abilities are checked through Gates and policies, not role names (ADR-6).

Charl asked that:
- only client administrators create boards;
- only administrators of a board change its structure. Charl chose a per-board list of administrators that client administrators manage. The board-admin-only changes are swimlanes (add, rename, reorder, archive, restore), board settings (name and description), managing labels, and archiving or restoring cards.

Every client-owned table carries `client_id` (ADR-5).

## Options considered
1. **Client administrators count as administrators of every board.** No new table.
   - Advantages: simplest; nothing to manage.
   - Disadvantages: a member can't be put in charge of one board without being made an administrator of the whole client.
2. **Client administrators plus the board's creator.** Uses `boards.created_by`, as archiving does today.
   - Advantages: no new table.
   - Disadvantages: once only client administrators create boards, this is the same as option 1; admin rights can't be handed to someone else.
3. **A `board_admins` list per board, managed by client administrators.** (Chosen by Charl.)
   - Advantages: any member can administer a particular board; client administrators stay in control.
   - Disadvantages: a new table, a screen to manage it, and one more lookup in each check.

## Decision
Proposed: option 3.

- New `board_admins` table: `client_id`, `board_id`, `user_id`, timestamps; primary key on (`board_id`, `user_id`). Rows are deleted with the board, the user or the client.
- A person administers a board if they are a platform administrator, an administrator of the board's client, or listed in `board_admins` for that board while still a member of its client.
- `BoardPolicy`:
  - `create`: platform and client administrators only. The creator is added to `board_admins`.
  - `update` (settings), `manageStructure` (swimlanes, labels, archiving and restoring cards), `archive` and `restore` (the board itself): board administrators. Structure changes are refused on archived boards, as now.
  - `manageAdmins` (add or remove board administrators): platform and client administrators.
  - `view` and `updateContents` stay open to every member: adding, editing and moving cards, assignees, comments, ticking labels on a card and checklists.
- The migration copies each existing board's `created_by` into `board_admins` when that person is still a member, so they keep the rights they have today.
- Removing someone from a client deletes their `board_admins` rows for that client.
- The board's Settings page gets a "Board administrators" section: client administrators add members from a list and remove them; board administrators see the list.
- Buttons and forms a person can't use are hidden: "New board", swimlane controls and swimlane dragging, label management, card archive and restore. The server refuses them with 403 either way.

## Consequences
Client administrators decide who runs each board, and members can still work on cards. Members lose rights they have today (creating boards, changing swimlanes, labels and settings, archiving cards), so existing member accounts will see fewer controls. Plan v0.1 Q3 (every member sees every board) is unchanged: board administrators don't affect who can see a board. Private boards or more board roles would need a new ADR.

## Approval and evidence
Approved by Charl on 2026-11-28 (Claude Code session, answer "yes").
Implemented in: commit 90f267f (branch feature/board-administrators, see REL-21). Tests: `tests/Feature/Client/BoardAdminControllerTest.php`, `tests/Feature/BoardAdminsMigrationTest.php`, and the updated board, swimlane, label and card archive tests in `tests/Feature/Client/`.
