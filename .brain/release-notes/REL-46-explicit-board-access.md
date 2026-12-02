# Release note draft: Members see only the boards they are given access to

- Created: 2026-12-02 22:42 Africa/Johannesburg
- Version/build: unversioned
- Release type: Major (existing members lose access to boards until an administrator grants it)
- Related PR/issue:
- Commit: 4fe2568 (branch feature/board-access-and-admin-charts)

## User-visible change
- Client and platform administrators still see every board. Other members see and work on only the boards a client administrator has given them access to (ADR-30).
- Each board's Settings page has a **Board access** section listing the client's administrators and the members with access. Client administrators add members from a list and remove them; board administrators see the list without controls.
- The **Invite someone** form on the Members page has **Boards they can see** checkboxes. The ticked boards are kept when the invitation is resent, shown on the pending invitation, and granted when it is accepted.
- Making someone a board administrator gives them access to that board.
- Removing someone's access also unassigns them from that board's cards, unfollows them and ends their administration of it.
- The Boards list, Overview, My tasks, Calendar and incoming cards chart show only boards and cards the member can see. Opening another board answers 403; the Card ID shortcut answers 404 for it.
- Cards can only be assigned to, or followed by, people who can see the board, and the pickers list only them. Card emails (assignment, move, comment, change digest) go only to people who can see the board when they are sent.
- A member with no boards is told that an administrator has to give them access.

## Security/compatibility impact
- Permissions: `BoardPolicy::view` and `updateContents` now need board access for members; new `manageMembers` ability for client and platform administrators. ADR-17's rule that every member sees every board is superseded.
- Migrations: two new tables, `board_members` and `board_invitation`. The `board_members` migration gives access only to members already listed as a board's administrators; every other existing member starts with no board access. Existing assignments and follows are kept (hidden while the member has no access).
- Configuration (build or deploy steps): run the migrations (`cd /opt/i2wt && docker compose -f docker-compose.prod.yml run --rm app php artisan migrate --force`) and rebuild the front-end assets (part of the image build). Tell client administrators before deploying that members will see no boards until access is granted.
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed on branch feature/board-access-and-admin-charts (not merged or deployed). Full feature suite passed locally on this commit alone: 621 tests. New tests: `tests/Feature/Client/BoardMemberControllerTest.php`, `tests/Feature/Client/BoardAccessTest.php`, `tests/Feature/BoardMembersMigrationTest.php`, and new cases in `tests/Feature/Client/InvitationControllerTest.php`, `tests/Feature/InvitationAcceptanceControllerTest.php` and `tests/Feature/CardFollowerNotificationsTest.php`. A deliberate break of the visibility filter made `BoardAccessTest` fail, confirming it catches leaks. Not checked in a browser. Approved as ADR-30 by Charl on 2026-12-02.

## Customer release note (draft)
**Choose who sees each board.** Administrators now decide which members can see each board. Give access when you invite someone, or at any time from a board's Settings. Members see only their boards on every page, and only people with access can be assigned to a board's cards.
