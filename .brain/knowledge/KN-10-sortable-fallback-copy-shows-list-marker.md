# Knowledge: SortableJS's dragged copy is moved to body and shows a list marker

- Date/time: 2026-11-28 19:22 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Validation status: Tested

## Context
Board drag and drop (ADR-8) uses SortableJS with `forceFallback: true` and `fallbackOnBody: true` (`resources/js/board.js`). Cards and swimlanes are `<li>` elements.

## Finding
In fallback mode, the copy that follows the pointer is a clone of the `<li>` appended to `<body>`, outside its `<ol>`. Tailwind's reset removes list markers from lists, not from list items, so the stray `<li>` showed a bullet. Classes set with `chosenClass` also land on that `<li>`, which has no rounded corners, so `ring-2` drew a square dark outline. `chosenClass` and `fallbackClass` take a single class name.

## Resolution or guidance
Set `fallbackClass` to a class that removes the marker (`.board-drag-fallback { list-style: none; }` in `resources/css/app.css`), and style the card inside the `<li>` rather than the `<li>` itself.

## Applicability and limitations
Any SortableJS list in fallback mode whose items are `<li>`. Not needed when items aren't list items.

## References
`resources/js/board.js`, `resources/css/app.css`, check "the dragged copy has no list marker" in `tests/Browser/drag_and_drop.py` (run with `tests/Browser/run.sh`).
