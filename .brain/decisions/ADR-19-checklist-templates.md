# ADR: Client-wide checklist templates, copied onto cards

- Created: 2026-11-28 20:01 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: None

## Context
Each card has one checklist (ADR-13), with items added one at a time in the card drawer's Checklist tab, saved in the background (REL-23). Charl asked that an administrator can create checklist templates available on every board of the client, and that users can find a template and add its items to a card from a dropdown.

Roles are per client (ADR-6); board administrators exist per board (ADR-17). Every client-owned table carries `client_id` (ADR-5). Checklist items are at most 300 characters (`ChecklistItem::MAX_LENGTH`) and ordered by gapped positions (ADR-7). Changes to a card are written to its log (ADR-12).

## Options considered
1. **Templates per client, managed by client administrators; applying one copies its items onto the card.**
   - Advantages: one set of templates for every board, as asked; a card's checklist stays editable on its own; changing or deleting a template never changes cards that already used it.
   - Disadvantages: improving a template doesn't update cards that used it earlier.
2. **Templates per board, managed by board administrators.**
   - Advantages: board administrators can run their own.
   - Disadvantages: not what was asked; the same template must be recreated on every board.
3. **Cards linked to a template instead of copying it.**
   - Advantages: a template change reaches every card.
   - Disadvantages: ticking items per card needs separate state; deleting a template affects cards; much more complex.

## Decision
Proposed: option 1.

- `checklist_templates`: `client_id`, `name` (up to 80 characters, unique per client regardless of capitals), `created_by`, timestamps.
- `checklist_template_items`: `client_id`, `checklist_template_id`, `body` (up to 300 characters, like checklist items), `position` (gapped integers, ADR-7), timestamps. A template has 1 to 50 items.
- Client administrators and platform administrators manage templates on a new **Checklist templates** page (`/{client}/checklist-templates`), linked in the sidebar for them, next to Members. They create, rename, edit and delete templates. Items are entered one per line in a text box; blank lines are ignored, and the order of the lines is the order of the items.
- New ability `manage-checklist-templates` (a Gate, like `manage-members`).
- In the card drawer's Checklist tab, anyone who can change the card's checklist (`BoardPolicy::updateContents`) sees **Add from template**: a search box that filters a dropdown of the client's templates by name (each shown with its number of items), and an Add button. Without JavaScript the dropdown works without the search.
- Applying a template copies its items, in order, to the end of the card's checklist, unticked. It saves in the background like other checklist changes. Items already on the card are kept; nothing is deduplicated.
- The card's log gets one entry: "added the checklist template Onboarding (5 items)" (new `ActivityType::ChecklistTemplateApplied`).
- Only the client's own templates can be applied; another client's template answers 404.

## Consequences
Teams can reuse standard checklists across boards in two clicks. Template changes only affect cards that use the template afterwards. Board administrators who aren't client administrators can't manage templates; that would need a new decision.

## Approval and evidence
Approved by Charl on 2026-11-28 (Claude Code session, answer "yes").
Implemented in: commit 0f16d08 (branch feature/board-administrators, see REL-24). Tests: `tests/Feature/Client/ChecklistTemplateControllerTest.php`, `tests/Feature/Client/CardChecklistTemplateControllerTest.php`.
