# ADR: Card followers, with move and comment emails and a 15-minute digest for other changes

- Created: 2026-11-30 10:22 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: None

## Context
Charl asked for followers on cards: the card's creator follows it automatically, anyone can follow or unfollow with a toggle, and a person can add someone else as a follower. Followers get an email when the card moves between swimlanes and when someone comments. Other changes are collected and sent in one email per 15-minute window.

Every change to a card already goes through `Card::recordActivity` (ADR-12), so the activity log is a complete, typed list of what happened. Client-owned tables carry `client_id` (ADR-5). Only client members may be linked to a card, and removing a membership must remove those links (ADR-11). Mail is queued on the database queue (ADR-11), and the live server runs a `queue` container but no scheduler, because `routes/console.php` schedules nothing (ADR-25). CLAUDE.md "Application Structure & Architecture" asks for approval before new dependencies; none are needed.

## Options considered
1. **Digest by a delayed queued job per card.** The first change after a quiet period opens a window on the card (`cards.follower_digest_since`) and queues a job delayed by 15 minutes. The job closes the window and emails each follower the activities recorded since it opened.
   - Advantages: runs on the existing queue worker; no scheduler container or deploy change; a card with no changes costs nothing.
   - Disadvantages: one pending job per busy card; the window state lives on `cards`.
2. **Digest by a scheduled command every minute.** Pending changes go into a `card_follower_notifications` table, and `schedule:run` sends the ones older than 15 minutes.
   - Advantages: easy to inspect pending notifications; the window is per follower if wanted.
   - Disadvantages: needs a `scheduler` service in `docker-compose.prod.yml` and on the server (ADR-25 has none); an extra table that duplicates the activity log.
3. **Email every change at once.**
   - Advantages: simplest.
   - Disadvantages: not what was asked; a burst of edits floods followers.

## Decision
Option 1, approved by Charl.

- `card_followers`: `client_id`, `card_id`, `user_id`, timestamps; unique on `card_id` + `user_id`; a `CardFollower` pivot with `BelongsToClient`, like `card_assignees`. `Card::followers()` and `User::followedCards()`.
- Creating a card makes its creator a follower, in the same transaction. The migration makes each existing card's creator a follower of it.
- **Follow / Following** toggle in the card panel for the viewer: any member who can view the board can follow or unfollow an active card for themselves.
- **Add follower**: anyone who can change the card (`BoardPolicy::updateContents`) can add any member of the client as a follower, and remove a follower. Only members of the card's client can follow.
- Following and unfollowing are not recorded in the activity log and send no email.
- Removing someone from a client, or their leaving, removes their follows in that client (`Membership::booted`, as for assignees).
- `Card::recordActivity` passes each new activity to `CardFollowerNotifier`:
  - `moved` (to another swimlane): queue `CardMovedMail` to each follower now.
  - `commented`: queue `CardCommentedMail` to each follower now, with the comment text (escaped, as in the panel).
  - `created`: nothing.
  - Every other type: open the card's digest window if none is open (an atomic `update ... where follower_digest_since is null`), and if this call opened it, dispatch `SendCardFollowerDigest` delayed by 15 minutes. Changes made while a window is open join it.
- The window is fixed, not sliding: it closes 15 minutes after its first change, so a busy card mails at most once per 15 minutes rather than never.
- `SendCardFollowerDigest` clears the window, reads the card's activities from the window start (excluding `created`, `moved` and `commented`, which have their own emails), and queues one `CardChangesDigestMail` per follower listing the changes in order, each with who made it and when (in the follower's time zone, ADR-10).
- Nobody is emailed about their own action: the person who moved or commented is skipped, and a digest leaves out a follower's own changes and is not sent if nothing is left.
- All three emails are queued, sent after commit, carry the card title, board, client and link, and say "You follow this card" with a pointer to unfollow on the card. They hold no secrets.

## Consequences
- People hear about the card's progress and conversation without being flooded by edits.
- No deploy change: the existing `queue` container runs the delayed jobs. If the queue is down, digests send late rather than being lost.
- An archived card's later restore or archive still goes into the digest; a deleted card's pending job does nothing.
- Assignees are not made followers automatically; that can be added later.
- One more place (`Membership::booted`) must clean up per-client links; a test guards it.

## Approval and evidence
Approved by Charl on 2026-11-30 (Claude Code session, answer "Approve as written"; no email when someone is added as a follower).
Implemented in commit 77ea62f (branch feature/card-followers, see REL-31). The routing described as `CardFollowerNotifier` is the private method `Card::notifyFollowersOf`, called from `Card::recordActivity`, to avoid a new folder under `app/`. The comment email shows the comment as a quote rather than a panel (see KN-15).
Tests: `tests/Feature/Client/CardFollowerControllerTest.php`, `tests/Feature/CardFollowerNotificationsTest.php`, `tests/Feature/CardFollowerMailTest.php`, `tests/Feature/CardFollowersMigrationTest.php`; full suite 572 passed on 2026-11-30 in the dev container, and 574 passed before the commit after the drawer was reordered (Priority, Assigned to, Followers).
