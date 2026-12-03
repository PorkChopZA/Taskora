# Release note draft: Over-limit clients choose the boards and members they keep

- Created: 2026-12-03 12:58 Africa/Johannesburg
- Version/build: unversioned
- Release type: Major (existing over-limit clients become read-only until an administrator chooses; ADR-34)
- Related PR/issue:
- Commit: 15ebb6e (branch feature/plan-nominations)

## User-visible change
- A client with more boards or members than its plan allows is read-only until a client administrator chooses what to keep. Pages still open, and a banner explains what to do. Administrators can still use the Plan pages, Support, and the member and invitation pages.
- New page **Settings → Plan → Keep**: a client administrator ticks the boards and members to keep, up to the plan's limits. They must keep at least one administrator, and themselves. The choice can be changed once every 30 days.
- After choosing:
  - Boards that aren't kept show "Not on your plan" in the board list and a read-only notice on the board.
  - Members who aren't kept can sign in and read, but can't change anything. They can't be assigned cards, given board access or made board administrators.
- Restoring an archived board is refused while it would put the client over its board limit.
- An invitation can't be accepted while the client has no room for another member. The person sees a "no room" page.
- Moving to a bigger plan, or archiving boards and removing members until the client fits, unlocks everything at once. Nothing is deleted.
- Client administrators get an email ("Choose what to keep on your i2wT plan") when a plan drops and leaves the client over its limits.
- Platform administrators: Admin → Billing has a new "Over limits" column showing whether each client is waiting for a choice. A "Let them choose again" button lifts a client's 30-day wait.

## Security/compatibility impact
- Permissions: `BoardPolicy` now also refuses changes on boards that aren't kept and by members who aren't kept, and refuses restoring a board over the limit. `EnsureClientIsWritable` refuses the same changes as a safety net.
- Migrations: `2026_12_03_104320_add_plan_nomination_columns` adds nullable `boards.kept_at`, `memberships.kept_at` and `clients.plan_nominated_at`.
- Configuration (build or deploy steps): run migrations, and rebuild the front-end assets (part of the image build). The daily `i2wt:billing` run now also clears old choices and counts clients waiting for one; it needs the server's scheduler (KN-20).
- Browser storage: none.
- API clients or integrations: none.
- **Release-day impact:** every client on Free with more than one active board or more than one member becomes read-only on deploy, until an administrator chooses. Tell their administrators before deploying.

## Validation
Committed on branch feature/plan-nominations and fast-forwarded into main on 2026-12-03 (main at 069dab4). Pushed to origin on 2026-12-03; not deployed yet. Full suite passed locally: 766 tests. New tests are in `tests/Feature/Client/PlanKeepTest.php`. Fourteen existing test files now put their client on Team (`ClientFactory::onPlan`), because they test other features with several people. Not checked in a browser. Approved by Charl (ADR-34, 2026-12-03).

## Customer release note (draft)
**Choose what to keep when your plan changes**
If your workspace has more boards or people than your plan allows, an administrator now chooses which ones to keep. Everything else stays where it is, read-only, so nothing is lost. Move to a bigger plan at any time to use it all again.
