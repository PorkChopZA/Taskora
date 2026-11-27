# ADR: Keep the Playwright browser check in the repo under tests/Browser

- Created: 2026-11-27 20:24 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: None

## Context
ADR-8 asks for a real-browser check before each release that touches the board, because feature tests can't drag. In Phase 5 it was a Playwright Python script in a scratch folder, run in `mcr.microsoft.com/playwright/python:v1.49.0-noble` (KN-8). REL-13 left open whether it belongs in the repo. Boost guidelines ask for approval before new base folders; Laravel Dusk is not installed; the suite uses PHPUnit.

## Options considered
1. **`tests/Browser/` with the Playwright Python script and a README, run with one documented `docker run` command; not part of `php artisan test`.**
   - Advantages: the check is versioned and repeatable by anyone; no PHP dependency; reuses what already worked.
   - Disadvantages: a second language in the test folder; it changes data on the board it uses, so it needs its own test client.
2. **Laravel Dusk.**
   - Advantages: PHP, integrated with Laravel.
   - Disadvantages: a new dev dependency, ChromeDriver in the container, and a rewrite of a working check.
3. **Keep it out of the repo.**
   - Advantages: nothing to maintain.
   - Disadvantages: the ADR-8 check depends on someone recreating a script.

## Decision
Proposed: option 1.

- `tests/Browser/drag_and_drop.py` and `tests/Browser/README.md`.
- The script creates its own client, board and member through the console, rather than editing existing data, and deletes them afterwards. Credentials come from environment variables, never from the file.
- Run before each release that touches the board or its scripts, and record the result in the release note.

## Consequences
The browser check becomes part of the project. It still runs by hand, not in CI; CI is a later decision.

## Approval and evidence
Approved by Charl on 2026-11-27 (Claude Code session, answer "Approve all six").
Implemented in: commit 73be504 (branch feature/phase-7-accounts, see REL-16).
