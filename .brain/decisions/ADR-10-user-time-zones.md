# ADR: Store times in UTC and show them in each user's time zone

- Created: 2026-11-27 20:24 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: None

## Context
v0.2 plan, Phase 7. The app runs in UTC (`config/app.php` `timezone`). Times show with a "UTC" label (REL-9), and "overdue" and "due this week" use the UTC date (REL-14), so in South Africa a card due today turns overdue at 02:00. Due dates are stored as plain dates (`cards.due_on`, REL-12). People in one client may be in different countries.

## Options considered
1. **Per-user time zone (IANA name on `users`, default `Africa/Johannesburg`).** Store UTC; convert for display; compute "today" in the user's zone.
   - Advantages: right for everyone, including clients spread across countries.
   - Disadvantages: two people can see a card's "overdue" state flip at different moments.
2. **Per-client time zone.**
   - Advantages: one answer per client; simpler to explain.
   - Disadvantages: wrong for anyone working away from the client's zone.
3. **Change the app time zone to `Africa/Johannesburg`.**
   - Advantages: one line.
   - Disadvantages: stored timestamps change meaning; wrong for anyone elsewhere; makes a later move to UTC hard.

## Decision
Proposed: option 1.

- `users.timezone`, a validated IANA name, default `Africa/Johannesburg`, set on the Account page (ADR-9).
- Timestamps stay UTC in the database and in `config/app.php`. A small view helper formats them in the signed-in user's zone. The "UTC" labels go.
- "Today", "overdue" and "due this week" use the user's local date. Due dates remain plain dates with no time zone.
- Console commands, jobs and emails use UTC unless they act for a specific user.

## Consequences
Dates read correctly for each person. Queries that compare dates take the user's "today" as a parameter instead of calling `today()`. Tests need cases on both sides of midnight.

## Approval and evidence
Approved by Charl on 2026-11-27 (Claude Code session, answer "Approve all six").
Implemented in: commit 73be504 (branch feature/phase-7-accounts, see REL-16).
