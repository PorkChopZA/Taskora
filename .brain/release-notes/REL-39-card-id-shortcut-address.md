# Release note draft: Open a card from its Card ID address

- Created: 2026-11-30 19:45 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor
- Related PR/issue: ADR-27
- Commit: dc4c0e3 (branch main)

## User-visible change
- Going to `/<Card ID>` (exactly 8 digits, for example `/13343150`) takes a signed-in user to that card's page when they may see it. Guests sign in first and are then taken to the card.
- A card the user may not see answers "not found", the same as a number that doesn't exist.
- Platform administrators: a client slug can no longer be all digits ("The slug needs at least one letter, so it can't be mistaken for a Card ID.").

## Security/compatibility impact
- Permissions: the same access rule as the card page (membership of the card's client, or platform administrator, and BoardPolicy::view); the card page checks again after the redirect. 404 rather than 403, so other clients' Card IDs aren't confirmed.
- Migrations: none.
- Configuration (build or deploy steps): none. Before deploying, check that no live client has an all-digit slug; an 8-digit one would be hidden behind the new address.
- Browser storage: none.
- API clients or integrations: none.

## Validation
Full suite passed locally (585 tests). New tests: `tests/Feature/CardShortcutTest.php`, and an all-digit slug case in `tests/Feature/Admin/ClientControllerTest.php`. Checked against the local site: a real Card ID redirected a guest to sign in. The live database's slugs were not checked.

## Customer release note (draft)
Share a card with just its Card ID: open i2wT followed by /<Card ID> to go straight to the card.
