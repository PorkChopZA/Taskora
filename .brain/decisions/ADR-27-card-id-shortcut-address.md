# ADR: Top-level Card ID shortcut address (/{card-id})

- Created: 2026-11-30 19:05 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: None

## Context
A client's home page is `/{client-slug}` (ADR-5), and a card's page is `/{client-slug}/boards/{board}/cards/{card-id}` (ADR-18). Charl asked for a short address made of only the Card ID, for example `/13343150`, that takes a signed-in user straight to that card if they may see it.

Card IDs are random 8-digit numbers, unique across all clients (ADR-18), so one number finds one card without knowing the client. Client slugs follow `^[a-z0-9]+(?:-[a-z0-9]+)*$` (3 to 40 characters), so today a slug may be all digits, and `/13343150` could also be a client's home page. No current client has an all-digit slug (checked on the local database 2026-11-30; the live database is not checked).

## Options considered
1. **A top-level `/{8 digits}` route registered before the client pages, and all-digit slugs refused from now on.**
   - Advantages: exactly the address asked for; one lookup; the slug rule stops a client ever being hidden behind the route.
   - Disadvantages: a small new limit on slugs; an existing all-digit slug on the live server (if any) would have to be renamed.
2. **A prefixed address, for example `/c/13343150`.**
   - Advantages: no clash with slugs, no slug rule change.
   - Disadvantages: not the address asked for; slightly longer.
3. **Look up the number inside the client route (`/{slug}` falls back to a card when no client matches).**
   - Advantages: no new route.
   - Disadvantages: mixes two meanings into one route; a numeric slug would still win and hide cards; harder to reason about.

## Decision
Option 1.

- `GET /{card}` where `{card}` is exactly 8 digits, behind `auth` (guests sign in first and come back to it), registered before the `/{client-slug}` pages. Named `cards.go`.
- The card is looked up by number across all clients (the ADR-5 client scope isn't active outside client pages). It redirects to `client.boards.cards.show` for the card's client and board, where the existing checks run again (`SetCurrentClient`, scoped bindings, `BoardPolicy::view`).
- Before redirecting, the same access rule is applied: the user is a member of the card's client (or a platform administrator) and `BoardPolicy::view` passes. A number that doesn't exist and a card the user may not see both answer 404, so the address can't be used to confirm that a card exists in another client. A suspended client's card redirects, and the client page shows the suspended page as it does today.
- Archived cards and cards on archived boards redirect like any other; the card page already handles them.
- Client slugs may no longer be all digits (`not_regex:/^\d+$/` in `ClientRequest`, with its own message). Existing slugs are not changed.

## Consequences
Anyone can share or type `i2wt/<Card ID>`. The redirect lands on the normal card page, so there is one place that decides what is shown. The route answers 404 rather than 403 for cards the user can't see. New all-digit client slugs are refused.

## Approval and evidence
Approved by Charl on 2026-11-30 (Claude Code session, answer "Approve as written").
Implemented in: commit dc4c0e3 (branch main, see REL-39). Tests: `tests/Feature/CardShortcutTest.php`, `tests/Feature/Admin/ClientControllerTest.php` (all-digit slug case).
