# ADR: Kanban data model (boards, swimlanes, cards) and ordering by gapped integers

- Created: 2026-11-27 19:27 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: None

## Context
Clients create boards, swimlanes and cards, and cards move between swimlanes like Trello (`docs/plan-v0.1-multi-tenant-kanban.md`). Order matters: cards are reordered inside a swimlane and moved between swimlanes, and swimlanes are reordered on a board. Tenancy follows ADR-5. Charl confirmed on 2026-11-27 that swimlanes are Trello-style columns (plan Q1).

## Options considered
For ordering:
1. **Integer `position` with gaps of 1024.** A move takes the midpoint between its new neighbours. When there is no gap left, the swimlane's cards are renumbered in one transaction.
   - Advantages: plain integers, easy to read and index; renumbering is rare and cheap at Kanban sizes.
   - Disadvantages: an occasional renumber writes every card in one swimlane.
2. **Contiguous integers (0, 1, 2, ...).**
   - Advantages: simplest.
   - Disadvantages: every move rewrites every card after the insertion point.
3. **Fractional or string keys (LexoRank).**
   - Advantages: almost never renumber.
   - Disadvantages: decimal precision or string keys are harder to reason about and need their own helper.

For deleting:
A. **Archive (`archived_at`) and restore.** B. **Hard delete.**

## Decision
Proposed: option 1 and A.

- `boards`: `client_id`, `name`, `description`, `created_by`, `archived_at`.
- `swimlanes`: `client_id`, `board_id`, `name`, `position`, `archived_at`. Index (`board_id`, `position`).
- `cards`: `client_id`, `board_id`, `swimlane_id`, `title`, `description`, `position`, `due_at`, `created_by`, `archived_at`. Index (`swimlane_id`, `position`). `board_id` is stored on cards so board queries don't need a join and so a move can be checked to stay on the same board.
- Positions start at 1024 and step by 1024. A move gets the IDs of the cards it lands between; the server computes the midpoint and renumbers the swimlane when the gap is under 1. Moves run in a transaction that locks the target swimlane's rows.
- A card can only move to a swimlane on the same board, in the same client.
- New boards get three swimlanes: "To do", "Doing" and "Done".
- Archived items are hidden by default and can be restored. Permanent deletion is a later decision.

## Consequences
Moves touch one row in the common case. Concurrent moves in the same swimlane are serialised by the row lock. If Q1 is answered "rows and columns", this ADR is superseded by one that adds a second axis.

## Approval and evidence
Approved by Charl on 2026-11-27 (Claude Code session, answer "Approve all four").
Implemented in: not yet (see the phases in `docs/plan-v0.1-multi-tenant-kanban.md`).
