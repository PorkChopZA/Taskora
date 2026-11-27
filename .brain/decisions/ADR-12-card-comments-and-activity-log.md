# ADR: Card comments and an append-only activity log in Taskora's own tables

- Created: 2026-11-27 20:24 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: None

## Context
v0.2 plan, Phase 9. Nobody can discuss a card or see what happened to it, and moves aren't recorded, so the Overview shows "recently updated" instead of "recently moved" (REL-14). Every client-owned table carries `client_id` (ADR-5). Boost guidelines ask for approval before new dependencies.

## Options considered
1. **Own tables: `card_comments` and `card_activities`, written by Taskora's own code in the same transaction as each change.**
   - Advantages: no package; a small, typed set of events that the card panel and Overview can read directly; `client_id` and `board_id` columns fit the tenancy rules and indexes.
   - Disadvantages: every action that changes a card must remember to record its activity (tests guard this).
2. **`spatie/laravel-activitylog`.**
   - Advantages: automatic logging of model changes.
   - Disadvantages: a new dependency; logs attribute changes generically (a move is "swimlane_id changed"), so readable events still need code; its table has no `client_id`, so tenancy needs extra work.

## Decision
Proposed: option 1.

- `card_comments`: `client_id`, `card_id`, `user_id`, `body` (plain text, up to 5,000 characters), `edited_at`, timestamps, soft deletes. Authors edit and delete their own; client administrators and platform administrators delete any (plan Q8). Bodies are escaped on output; no HTML or Markdown.
- `card_activities`: `client_id`, `board_id`, `card_id`, `user_id` (nullable), `type` (an `ActivityType` enum), `data` (JSON: for example from and to swimlane names), `created_at`. Append-only: no update or delete routes.
- Types: created, moved, renamed, description changed, due date set, due date cleared, assigned, unassigned, archived, restored, commented. Labels and checklists add theirs in Phase 10.
- Each card action writes its activity in the same database transaction as the change.
- The card panel shows comments and activity in one timeline, newest first. The Overview's "Recently updated" becomes **Recently moved**, from `moved` activities.

## Consequences
Cards gain a history and a conversation without a new dependency. The activity table grows with use; pruning or archiving it is a later decision.

## Approval and evidence
Approved by Charl on 2026-11-27 (Claude Code session, answer "Approve all six").
Implemented in: commit e83f2c6 (branch feature/phase-9-comments-activity, see REL-18).
