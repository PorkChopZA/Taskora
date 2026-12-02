# ADR: Members see only the boards a client administrator gives them access to

- Created: 2026-12-02 22:10 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: ADR-17 in part (its rule that every member sees every board)

## Context
Today every member of a client sees every board of that client and works on its cards (`docs/plan-v0.1-multi-tenant-kanban.md` Q3; `app/Policies/BoardPolicy.php` `view` and `updateContents` only check membership). ADR-17 kept this and said "Private boards or more board roles would need a new ADR".

Charl asked that a client administrator still invites members, but must give each member access to each board explicitly.

Rules that apply: abilities are Gates and policies, not role names (ADR-6); every client-owned table carries `client_id` (ADR-5); leaving a client unassigns, unfollows and ends board administration (ADR-11, ADR-26, ADR-17, `app/Models/Membership.php`).

Places that list boards or cards across a client and so must respect access: the board list, the Overview (home), My tasks, the Calendar, Incoming cards, the Card ID shortcut (ADR-27), and the assignee, follower and board-administrator pickers.

## Options considered
1. **A `board_members` list per board, managed by client administrators.** Client and platform administrators see every board; members see only the boards they are listed on.
   - Advantages: exactly what was asked; same shape as `board_admins` (ADR-17), so the pattern is familiar; client administrators stay in control.
   - Disadvantages: a new table, a screen to manage it, and every cross-board query needs a filter.
2. **A "private" flag per board, plus a member list for private boards only.** Public boards stay open to every member.
   - Advantages: less to manage for clients that want most boards open.
   - Disadvantages: not what was asked (access would still be implicit for public boards); two rules to explain and test.
3. **Groups or teams, with boards shared to groups.**
   - Advantages: scales for large clients.
   - Disadvantages: much more to build; not needed at current client sizes.

## Decision
Proposed: option 1.

- New `board_members` table: `client_id`, `board_id`, `user_id`, timestamps; primary key (`board_id`, `user_id`), index (`client_id`, `user_id`). Rows are deleted with the board, the user or the client.
- A person can see and work on a board if they are a platform administrator, an administrator of the board's client, or a member of the client listed in `board_members` for that board.
- `BoardPolicy`: `view` and `updateContents` use the rule above. New `manageMembers` ability: platform and client administrators only. Board administrators (ADR-17) must also have access: making someone a board administrator gives them access, and removing their access ends their board administration.
- Removing a member's access to a board unassigns them from that board's cards, unfollows them, and ends their administration of it, the same as leaving a client does for the whole client.
- Every cross-board page listed in Context shows only boards the person can see. The assignee, follower and board-administrator pickers offer only people who can see the board. The Card ID shortcut answers 404 for a board the person can't see.
- Managing access: a "Board access" section on the board's Settings page (client administrators add and remove members), and boards to tick on the invitation form. The ticked boards are stored with the invitation (`board_invitation`: `client_id`, `invitation_id`, `board_id`), carried over when it is resent, and granted when it is accepted.
- A member with no boards sees an empty board list that says a client administrator has to give them access.
- Existing data: existing members start with no board access; client administrators grant it from scratch. The only exception is members already listed as a board's administrators (ADR-17): a client administrator chose them for that board, so the migration gives them access to it.
- The migration does not delete existing assignments or follows on boards a member can no longer see, so nothing is lost if access is granted again. Those cards are hidden from the member's pages, and every email about a card (assignment, move, comment, change digest) is sent only to people who can see its board when it is sent.

## Consequences
Client administrators decide who sees each board; members no longer see boards they weren't given. On deploy, existing members see no boards (apart from boards they administer) until an administrator grants access, so administrators should be told before the release. Administrators have one more step after inviting someone (or after creating a board). A client administrator demoted to member keeps only the boards they are listed on. Every new cross-board feature must filter by access; tests cover each existing page.

## Approval and evidence
Approved by Charl on 2026-12-02 (Claude Code session, answers "Approve", "Start with no access", "Invite form + board Settings").
Implemented in: commit 4fe2568 (branch feature/board-access-and-admin-charts, see REL-46). Tests: `tests/Feature/Client/BoardMemberControllerTest.php`, `tests/Feature/Client/BoardAccessTest.php`, `tests/Feature/BoardMembersMigrationTest.php`, and new cases in `tests/Feature/Client/InvitationControllerTest.php`, `tests/Feature/InvitationAcceptanceControllerTest.php` and `tests/Feature/CardFollowerNotificationsTest.php` (full suite on that commit: 621 passed on 2026-12-02).
