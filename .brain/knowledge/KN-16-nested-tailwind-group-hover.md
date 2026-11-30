# Knowledge: A Tailwind `group` inside another `group` shows every `group-hover` child at once

- Date/time: 2026-11-30 11:27 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Validation status: Tested

## Context
Tailwind CSS v4, building the activity sparkline on the Boards page (REL-33). Each board tile is an `<a class="group ...">` (its chevron moves on hover). The sparkline's per-day hover columns also used `group` with `group-hover:block` tooltips, copied from `resources/views/components/line-chart.blade.php`.

## Finding
`group-hover:*` matches when any ancestor with the `group` class is hovered, not only the nearest one, so hovering anywhere on the tile showed all 30 tooltips, hairlines and dots at once. A Playwright screenshot of the hovered tile showed every tooltip stacked. With a named group (`group/point` on the column, `group-hover/point:block` on its children) only the hovered day showed.

## Resolution or guidance
Use named groups (`group/<name>` and `group-hover/<name>:`) in any component that can be placed inside another `group`, such as a link tile or list row. Rebuild the front-end after adding them.

## Applicability and limitations
Any Tailwind `group-*` variant (`group-hover`, `group-focus`, and so on). `line-chart.blade.php` still uses an unnamed group; that is fine while nothing around it is a `group`.

## References
`resources/views/components/sparkline.blade.php`, `resources/views/client/boards/index.blade.php`, REL-33.
