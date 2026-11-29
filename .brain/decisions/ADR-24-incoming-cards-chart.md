# ADR: Incoming cards chart on the overview, drawn as server-side SVG

- Created: 2026-11-29 18:08 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: None

## Context
Charl asked for a line chart on a client's Overview (`client.home`) that shows incoming tasks over time, like a "unique visitors" chart: a 24 Hours / 7 Days / 30 Days switch, the date range on the right, a total on the left and a soft filled line. People can filter it by board, and switch between all incoming cards and cards assigned to them.

The app has no chart library (`package.json`: Tailwind, Tiptap, SortableJS). CLAUDE.md ("Application Structure & Architecture") says dependencies must not change without approval. The Overview already draws a small bar chart in Blade with plain HTML. Times are shown in the viewer's own time zone (ADR-10). Only active boards are listed to members (plan Phase 3).

## Options considered
1. **Server-rendered inline SVG in a Blade component, refreshed by fetching a partial.**
   - Advantages: no new dependency; works without JavaScript (the filters are a plain GET form); uses the theme's colours; easy to test with feature tests that read the HTML.
   - Disadvantages: hover tooltips are simple (`<title>` on each point) rather than a rich chart library's; axes and scaling are our own small amount of code.
2. **A chart library (for example Chart.js or ApexCharts) fed by a JSON endpoint.**
   - Advantages: rich tooltips and animation out of the box.
   - Disadvantages: a new dependency (needs approval); a second rendering path; the chart is blank without JavaScript; harder to test from PHP.

For "incoming":

- **All cards:** a card counts when it is created (`cards.created_at`).
- **Assigned to me:** a card counts when it is assigned to the viewer (`card_assignees.created_at`), because that is when it arrived for them, even if the card is older.

## Decision
Proposed: option 1.

- New route `GET /{client}/incoming-cards` (`client.incoming-cards`), any member, returning only the chart card's HTML. The Overview renders the same partial on first load.
- Filters are query parameters: `range` = `24h` (hourly, 24 points, default), `7d` (daily, 7 points) or `30d` (daily, 30 points); `board` = an active board's id or empty for all; `scope` = `all` (default) or `mine`. Unknown values fall back to the defaults; a board from another client is ignored.
- The Overview reads the same parameters, so the filter form works without JavaScript. With JavaScript, changes fetch the partial, swap it in place and update the address bar.
- Counting includes cards that were archived after they came in, on active boards only. Buckets use the viewer's time zone.
- The chart is a `<x-line-chart>` Blade component: inline SVG with a light grid, y-axis ticks, x-axis labels, a filled area under the line, and a `<title>` per point for the exact count. Colours come from the theme (`primary`).

## Consequences
The Overview shows how much new work arrives and when, per board or just for the viewer. No dependency is added. If richer charts are wanted later (zoom, several series), a chart library can replace the component under a new ADR.

## Approval and evidence
Approved by Charl on 2026-11-29 (Claude Code session, answer "Approve").
Implemented in: commit 6d349a6 (branch main, see REL-28). Tests: `tests/Feature/Client/IncomingCardsControllerTest.php`, `tests/Feature/SetCurrentClientTest.php`.
