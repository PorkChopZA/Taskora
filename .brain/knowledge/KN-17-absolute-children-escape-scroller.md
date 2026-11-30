# Knowledge: Absolutely positioned children escape an overflow scroller that isn't positioned, and phones then zoom the whole page out

- Date/time: 2026-11-30 12:04 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Validation status: Tested

## Context
The board page (`resources/views/client/boards/show.blade.php`) puts its swimlanes in a sideways-scrolling `div` (`overflow-x-auto`). Charl reported that on a phone, opening a card with a long title made the screen stretch sideways.

## Finding
The title wasn't the cause. At 390px wide, the board page alone had `document.documentElement.scrollWidth` of 880. Everything visible was clipped by the scroller, but its `sr-only` labels and buttons (`position: absolute`) had no positioned ancestor inside the scroller. Their containing block was outside it, so it didn't clip them, and they set the page's width. A mobile browser (Playwright `is_mobile`) then widened the layout viewport to 881px. Full-width fixed elements such as the card drawer (`w-full`) grew to match, so the drawer's header stretched with the title in it. Adding `relative` to the scroller made scrollWidth 390.

## Resolution or guidance
- Give every `overflow-*` scroller `relative` (or another positioned value) when it can hold absolutely positioned content, including `sr-only` text and dropdowns.
- To find this kind of overflow, look for elements past the viewport whose containing block is outside every clipping ancestor; a plain "widest element" search misses them because the visible content looks clipped.

## Applicability and limitations
Any page with a scroller holding `position: absolute` descendants. Tested in Chromium at 390x844 (mobile and desktop modes) and 844x390.

## References
`resources/views/client/boards/show.blade.php` (board scroller), `resources/views/client/boards/card-panel.blade.php` (header that now wraps on phones).
