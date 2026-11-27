# ADR: Drag and drop with SortableJS and small JSON move requests

- Created: 2026-11-27 19:27 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: None

## Context
Cards move between swimlanes and are reordered by dragging, as in Trello (`docs/plan-v0.1-multi-tenant-kanban.md`). Taskora renders with Blade and has no JavaScript framework; `resources/js/app.js` holds a small vanilla script (ADR-4). Boost guidelines say not to change dependencies without approval. Drag and drop must work with touch, and moving must also be possible from the keyboard.

## Options considered
1. **SortableJS (MIT, no dependencies) plus a small script that sends each drop as a JSON request.**
   - Advantages: one small, mature package; touch support and drag between lists built in; stays with Blade and vanilla JS.
   - Disadvantages: one new npm dependency; the client-side state is the DOM, so a failed save must undo the move.
2. **The browser's native HTML drag and drop, no package.**
   - Advantages: no dependency.
   - Disadvantages: no touch support on mobile; awkward drop-position logic and visuals to write and maintain.
3. **Livewire (with its sortable plugin).**
   - Advantages: server-driven components; less hand-written JS overall.
   - Disadvantages: a new framework layer for the whole app; a bigger change than this feature needs.

## Decision
Proposed: option 1.

- Add `sortablejs` as an npm dependency, imported only where a board is shown.
- Swimlanes and cards are sortable. A drop sends `PATCH /{client}/cards/{card}/move` (or `/swimlanes/{swimlane}/move`) with the target swimlane and the IDs of the neighbours. The server decides the position (ADR-7).
- If the request fails, the card goes back to where it was and an error message is shown.
- Every card has a "Move to" menu (swimlane and position) that uses the same endpoint, for keyboard and screen-reader users.
- Live updates for other viewers are out of scope here (a later Laravel Reverb decision).

## Consequences
One new front-end dependency, kept to the board page. The server stays the source of truth for order. A real-browser check is needed before each release that touches the board, because feature tests can't drag.

## Approval and evidence
Approved by Charl on 2026-11-27 (Claude Code session, answer "Approve all four").
Implemented in: not yet (see the phases in `docs/plan-v0.1-multi-tenant-kanban.md`).
