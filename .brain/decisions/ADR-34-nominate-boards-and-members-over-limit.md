# ADR: Over-limit clients nominate the boards and members they keep

- Created: 2026-12-03 12:40 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: ADR-33, option 4 only ("A client over its plan's limits"); the rest of ADR-33 stands

## Context
Charl's problem statement (2026-12-03, Claude Code session): when a client's subscription lapses, the client falls back to Free, which allows 1 member and 1 board. A client with many members and boards keeps using all of them, because ADR-33 chose option 4a: "Nothing is removed or locked… only adding more is refused" (ADR-33, Decision → Limits). The plan limits therefore have no effect on anyone who has already grown past them.

Charl's proposal: when a client drops to a lower plan, a client administrator nominates the boards and members to keep, up to the plan's allowance. Boards are read-only until nominated, and members are read-only until nominated.

Answers on 2026-12-03 (Claude Code session):
- **Applies to every over-limit client**, including today's Free clients that ADR-33 let keep everything. Client administrators are told before release.
- **Until a nomination is made, all boards and all members are read-only**, as proposed. Nothing is pre-selected.
- **A nomination can be changed at most once every 30 days**; upgrading lifts the limits at once.
- **A member who isn't nominated can sign in and view** the boards they had access to, but can't change anything.

Rules that apply: billing never deletes data (ADR-33, i2wS ADR-22); `App\Billing\PlanLimits` is the only place that answers plan questions (ADR-33); abilities are gates and policies (ADR-6); archived boards don't count towards `max_boards` and are already read-only (ADR-33, `BoardPolicy::updateContents`); whole-client read-only after an unpaid grace period stays as it is (`EnsureClientIsWritable`, ADR-33).

## Options considered
1. **What happens over the limit.**
   - (a) Keep ADR-33's 4a (nothing locked). Advantages: nobody is surprised. Disadvantages: limits don't bind anyone already over them; a lapsed Team client keeps Team-sized use on Free.
   - (b) Nominate what to keep; the rest is read-only (Charl's proposal). Advantages: limits bind; nothing is deleted; upgrading restores everything at once. Disadvantages: over-limit clients are read-only until an administrator acts; every existing multi-board or multi-person Free client is affected on release day.
   - (c) Lock the newest boards and members automatically. Advantages: no action needed. Disadvantages: the client doesn't choose what matters to them; locking the wrong board is worse than asking.
2. **Where the nomination is stored.**
   - (a) A nullable `kept_at` timestamp on `boards` and on `memberships`, and `plan_nominated_at` on `clients`. Advantages: one column per row; easy to query ("boards kept or client within limit"); no new model. Disadvantages: a column that means nothing while the client is within its limits.
   - (b) A separate `plan_nominations` table (client, board or user). Advantages: the nomination is one record set. Disadvantages: polymorphic rows, a new model and extra joins in every policy check.
3. **Swapping after nominating.**
   - (a) Once every 30 days (chosen). (b) Any time: a Free client could rotate boards and use them all. (c) Only by upgrading: too rigid when a project ends.

## Decision
1b, 2a, 3a.

**When a client is over its limits**
- A client is **over its limits** when its active (not archived) boards exceed `max_boards`, or its memberships exceed `memberCapacity`. `PlanLimits` answers `isOverLimits(Client)`, `needsNomination(Client)`, `isBoardKept(Board)` and `isMemberKept(Client, User)`.
- Within its limits, nothing is locked and any `kept_at` values are ignored (and cleared the next time the plan or counts change).
- Over its limits:
  - A board is **kept** when it has `kept_at`; a member is kept when their membership has `kept_at`.
  - A nomination is **valid** only when the kept boards are at most `max_boards`, the kept members at most `memberCapacity`, and at least one kept member is a client administrator. Without a valid nomination, nothing is kept: **all boards and all members are read-only**.
  - A further downgrade that makes the nomination too large invalidates it, so the client is fully read-only again until an administrator nominates.

**What read-only means**
- A board that isn't kept: anyone who could see it can still open it and read its cards, comments and activity. Nobody can change its cards, swimlanes, labels, settings or members, comment on it, or archive it (`BoardPolicy::update`, `updateContents`, `manageStructure`, `manageAdmins`, `manageMembers`, `archive` all check `isBoardKept`). The board shows a "Not on your plan" badge.
- A member who isn't kept: they can sign in and open the boards they have access to, read-only, on every board including kept ones. They can't be assigned cards, added to boards or made board administrators, and they don't appear in those pickers. Their assignments, follows and board access stay, so nothing is lost when they are kept again.
- What stays open while over the limit and not nominated, as for an unpaid read-only plan (`EnsureClientIsWritable::ALLOWED`): **Settings → Plan** (including the new Keep page), **Support**, and managing members and invitations. Only client administrators use these. A client administrator who isn't kept can still nominate, because nominating is how the client gets out.
- Archived boards stay as they are. Restoring an archived board is refused while it would put the client over `max_boards` (otherwise archive and restore could rotate boards past the limit).
- Open invitations can't be accepted while accepting would put the client over `memberCapacity`. They stay open until they expire, and a client administrator can cancel them.
- Platform administrators aren't members of the client, so they don't count, and they aren't locked out of a client's boards.

**Nominating**
- A new **Settings → Plan → Keep** page, for client administrators only, lists the active boards and the members with checkboxes and shows "x of y" against the plan's limits. Saving checks the limits and that the administrator saving it keeps themselves, sets `kept_at` on the chosen rows, clears it on the rest, and sets `clients.plan_nominated_at`.
- A nomination can be **changed once every 30 days** from `plan_nominated_at`. It can always be made when there is no valid nomination (first time, or after a further downgrade). A platform administrator can clear the 30-day wait from the admin Billing page.
- Upgrading, or archiving boards and removing members until the client is within its limits, unlocks everything at once, with no nomination needed.

**Telling people**
- While a client needs a nomination, every member sees a banner: client administrators get "Your plan allows x boards and y members. Choose what to keep" with a link to the Keep page; other members get "Read-only until an administrator chooses what to keep on the plan."
- When a client first becomes over its limits without a valid nomination (lapsed or cancelled subscription, plan set by hand, further downgrade), its client administrators get an email. The daily `i2wt:billing` run also reports how many clients need a nomination.
- Members who aren't kept see "Your access is read-only on this plan" on the client's pages.

**Release**
- Migration adds `boards.kept_at`, `memberships.kept_at` and `clients.plan_nominated_at`, all null. On release, every client over Free's limits becomes fully read-only until an administrator nominates. Client administrators must be emailed **before** the release, with the date and a link to the Plan page.

## Consequences
Plan limits now bind clients who are already over them, and a lapsed subscription can no longer keep Team-sized use on Free. Nothing is deleted: kept rows, assignments and access come back the moment the client upgrades. The cost is a hard stop for over-limit clients until an administrator acts, including on release day. Every write path on a board needs the extra `isBoardKept` check and every member-facing picker needs the kept filter, so tests must cover each policy ability for an unkept board and an unkept member. The 30-day rule needs a support path, which is the platform administrators' reset.

ADR-33's status records that its option 4 is superseded by ADR-34.

## Approval and evidence
Approved by Charl on 2026-12-03 (Claude Code session, answer "approve").
Implemented in: commit 15ebb6e (branch feature/plan-nominations, fast-forwarded into main and pushed on 2026-12-03; see REL-54). Tests: `tests/Feature/Client/PlanKeepTest.php`; 14 existing test files now put their client on Team (`ClientFactory::onPlan`) because they test other features with several people.
Implementation notes: a choice is cleared by the daily `i2wt:billing` run once the client is back within its limits, not at the moment the plan changes. "Let them choose again" on Admin → Billing moves `plan_nominated_at` back 30 days, so the current choice stays in force until the client saves a new one. Members who aren't kept can still be added as card followers; only assigning, board access and board administration are refused.
