# ADR: Board labels in a fixed colour set, and one checklist per card

- Created: 2026-11-27 20:24 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: None

## Context
v0.2 plan, Phase 10. Cards can't be tagged or broken into steps. The theme (ADR-4) defines colour tokens in `resources/css/app.css`; Tailwind only generates classes it finds in the source, so arbitrary user colours would need inline styles. Ordering follows ADR-7.

## Options considered
1. **Labels per board, with a fixed set of eight named colours; one checklist per card.**
   - Advantages: boards can have their own vocabulary; colours stay on-theme and readable in both light text and chips; a single checklist covers most needs.
   - Disadvantages: the same label must be recreated on each board; no custom colours; no multiple named checklists.
2. **Labels shared across the whole client; free colour picker; several checklists per card.**
   - Advantages: one vocabulary per client; more flexible.
   - Disadvantages: label lists get long and mixed across unrelated boards; free colours break contrast and need inline styles; more UI.

## Decision
Proposed: option 1.

- `labels`: `client_id`, `board_id`, `name` (up to 40 characters), `colour` (one of `App\Enums\LabelColour`: eight colours mapped to Tailwind classes in code). `card_label` pivot with `client_id`.
- A card's labels must come from its own board. Deleting a label removes it from cards.
- `checklist_items`: `client_id`, `card_id`, `body` (up to 300 characters), `position` (gapped integers, ADR-7), `completed_at`.
- Card faces show label colours with names for screen readers, and checklist progress such as 2/5.
- Label and checklist changes write activity rows (ADR-12).

## Consequences
Small, consistent tags and simple step lists. Client-wide labels or several checklists would need a new ADR.

## Approval and evidence
Approved by Charl on 2026-11-27 (Claude Code session, answer "Approve all six").
Implemented in: commit fbdef6c (branch feature/phase-10-labels-checklists, see REL-19).
