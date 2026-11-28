# Knowledge: Rules in @layer components lose to Tailwind utility classes

- Date/time: 2026-11-28 19:22 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Validation status: Tested

## Context
Tailwind CSS 4 (`resources/css/app.css`). Styling the dragged card, whose `<a>` already has `border-line` and `shadow-xs`.

## Finding
Tailwind 4 uses native cascade layers, and the `utilities` layer comes after `components`. A rule in `@layer components` that sets `border-color` or `box-shadow` had no effect on an element with border or shadow utility classes, however specific the selector. The screenshot was unchanged until the rules moved outside any layer; unlayered styles beat all layers.

## Resolution or guidance
To override an element's utility classes from CSS, write the rule outside `@layer` (as the drag rules in `resources/css/app.css` are) or change the classes in the markup. Keep `@layer components` for styles that utilities should be able to override.

## Applicability and limitations
Tailwind 4 with `@import 'tailwindcss'`. Tailwind 3 ordered layers differently.

## References
`resources/css/app.css` (the `.board-drag-*` rules), screenshot `dragging-card.png` from `tests/Browser/run.sh`.
