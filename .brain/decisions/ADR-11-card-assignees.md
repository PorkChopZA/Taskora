# ADR: Cards can have several assignees, all members of the card's client

- Created: 2026-11-27 20:24 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: None

## Context
v0.2 plan, Phase 8. Cards have no owner, so the sidebar's **My tasks** is a placeholder and the Overview can't show "my cards" (REL-14). Tenancy follows ADR-5; members and roles follow ADR-6 (one user can be in several clients).

## Options considered
1. **Several assignees per card, in a `card_assignees` table (`client_id`, `card_id`, `user_id`).**
   - Advantages: matches Trello and how teams pair on work; one table.
   - Disadvantages: "who owns this?" can have more than one answer.
2. **One assignee per card (`cards.assignee_id`).**
   - Advantages: simplest; one clear owner.
   - Disadvantages: pairs and reviewers can't both be on a card; changing later means a migration.

## Decision
Proposed: option 1.

- `card_assignees`: `client_id`, `card_id`, `user_id`, timestamps; unique on `card_id` + `user_id`; uses `BelongsToClient`.
- Only people with a membership in the card's client can be assigned. Any member can assign and unassign anyone in the client (plan Q3: all members work on all boards).
- Removing someone from a client, or their leaving, deletes their assignments in that client, in the same transaction.
- **My tasks** at `/{client}/my-tasks` lists your assigned active cards in that client, grouped by due date. The Overview's "Needs attention" gains **Assigned to me**.
- When someone assigns another person, Taskora emails that person (plan Q7, answered yes): the card title, board and client, and a link to the card. No email when you assign yourself, and none for unassigning. The email is queued and holds no secrets.

## Consequences
"My cards" becomes real, and people hear when work is handed to them. Every place that removes a membership must also remove assignments; a test guards that. Emails need a running queue worker (`QUEUE_CONNECTION=database`); until a `queue` service is added to `docker-compose.yml`, development runs `php artisan queue:work` by hand.

## Approval and evidence
Approved by Charl on 2026-11-27 (Claude Code session, answer "Approve all six").
Implemented in: commit 905a23c (branch feature/phase-8-assignees, see REL-17).
