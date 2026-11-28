# ADR: Card priority with four fixed levels

- Created: 2026-11-28 21:05 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: None

## Context
Cards have no priority. Charl asked for one with four levels in pastel colours: Critical (red), High (yellow), Medium (blue) and Low (grey). New cards start at Medium, and the priority is changed in the card drawer above "Assigned to".

Label colours are a fixed set mapped to Tailwind classes in an enum (`App\Enums\LabelColour`, ADR-13), because Tailwind only generates classes it finds in the source. Card changes are written to the card's log (ADR-12). The drawer saves labels and the checklist in the background (REL-23). Anyone who can change a card's contents can change its labels and assignees (`BoardPolicy::updateContents`).

## Options considered
1. **A `priority` column on `cards` holding one of four fixed values (a PHP enum), default Medium.**
   - Advantages: simple to query, sort and filter later; colours stay on-theme; every card always has a priority.
   - Disadvantages: the four levels and their names are fixed in code; changing them needs a release.
2. **Priorities as a per-client list that administrators manage.**
   - Advantages: clients choose their own levels and colours.
   - Disadvantages: not asked for; needs a management page; sorting by priority needs an order column.
3. **Use labels named Critical, High and so on.**
   - Advantages: no new code.
   - Disadvantages: a card could have several priorities or none; no default; can't sort.

## Decision
Proposed: option 1.

- `cards.priority`: string, not null, default `medium`. Existing cards become Medium.
- `App\Enums\CardPriority`: `Critical` (`critical`), `High` (`high`), `Medium` (`medium`), `Low` (`low`), with pastel chip classes: red-100/red-700, yellow-100/yellow-800, blue-100/blue-700, gray-100/gray-700.
- New cards start at Medium.
- The card drawer's right-hand column gets a **Priority** box above **Assigned to**: a dropdown that saves as soon as it changes, in the background, like labels. Without JavaScript a Save button shows.
- Changing priority needs `BoardPolicy::updateContents` (any member, not on archived boards or cards). Read-only viewers see the priority as a chip.
- The card's Logs record "changed the priority from Medium to High" (new `ActivityType::PriorityChanged`).
- Cards on the board, in the calendar and in My tasks show the priority as a small pastel chip, except Medium, so that only cards that stand out are marked.

## Consequences
Every card has a clear priority, and the board highlights critical, high and low cards. Sorting or filtering by priority can be added later on the same column. Different levels per client would need a new ADR.

## Approval and evidence
Approved by Charl on 2026-11-28 (Claude Code session, answer "yes").
Implemented in: commit 4a5b52c (branch main, see REL-26). Tests: `tests/Feature/Client/CardPriorityControllerTest.php`.
Implementation note: at Charl's request after approval, lists show the priority as a solid pastel dot with a tooltip instead of a written chip; the drawer still shows a chip.
