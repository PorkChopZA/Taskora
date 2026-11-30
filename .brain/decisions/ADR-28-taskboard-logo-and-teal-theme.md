# ADR: Taskboard logo and a teal theme

- Created: 2026-11-30 20:24 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: ADR-4 in part (the Primary colour and the logo gradient and outline; the rest of ADR-4 stands)

## Context
ADR-4 set the app's look: a violet primary colour (`#7B6CF0`) and a logo mark made of a violet gradient circle with a check-badge icon. The browser tab uses Laravel's default favicon, and emails use Laravel's default mail header (the app name as text).

Charl added a Taskboard logo (`docs/Taskboard Logo.svg`): a teal (`#0f766e`) circle and swoosh, an amber (`#f5b82e`) globe and a script "T". Charl asked for it to be used in the sidebar, on the sign-in pages, as the browser tab icon and in emails, and was asked whether the app's colours should follow it.

## Options considered
1. **Keep violet; change only the logo.**
   - Advantages: smallest change; nothing else moves.
   - Disadvantages: the logo's teal and amber clash with violet buttons, links and active items.
2. **Switch the primary colour to the logo's teal.** (Charl's choice.)
   - Advantages: the app and its logo match; `#0f766e` on white has a contrast ratio of about 5.5:1, so text and icons stay readable (WCAG AA).
   - Disadvantages: every primary-coloured element changes at once; the default board colour (brand) is now close to the Teal label colour.

## Decision
Option 2.

- `--color-primary` becomes `#0f766e`. Views keep using the `primary` token, so no view changes are needed for it.
- The logo replaces the gradient circle in `x-brand-mark` (sidebar and guest pages). The `brand-from`, `brand-to` and `brand-ring` tokens are removed.
- A cleaned copy of the logo (Inkscape metadata removed) is served from `public/` and used as the SVG favicon.
- Emails show the logo as a PNG in the mail header, because many email programs (Gmail, Outlook) don't show SVG images. Only the mail header (and the button colour in the mail theme) are published from Laravel's mail views.
- Amber stays in the logo only; it is not added as a UI colour.

## Consequences
The whole app turns teal. The "T" in the source logo is live text in the Segoe Script font, which most devices don't have; it must be converted to a path (Inkscape: Path, Object to Path) before the PNG and favicon files can be made correctly.

## Approval and evidence
Approved by Charl on 2026-11-30 (Claude Code session, answers "Sidebar and sign-in page, Browser tab icon, Emails" and "Switch to the logo's teal").
Implemented in: commit c96ed2e (branch main, see REL-40). Tests: `tests/Feature/CardAssignedMailTest.php`. The email PNG is a stopgap without the "T" until the source logo's text is converted to a path.
