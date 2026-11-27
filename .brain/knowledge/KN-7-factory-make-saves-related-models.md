# Knowledge: Factory make() still saves the related models its definition creates

- Date/time: 2026-11-27 19:49 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Validation status: Observed

## Context
Phase 2, checking URL generation in tinker against the dev database with `App\Models\Membership::factory()->make([...])`. `MembershipFactory` defines `client_id => Client::factory()` and `user_id => User::factory()`.

## Finding
`make()` didn't save the membership, but it did save a new client ("Pollich PLC") and a new user in `taskora_dev`. Factories resolve nested factories in the definition by creating them, even when the outer model is only made. Both rows were found by their creation time and deleted (no memberships referenced them).

## Resolution or guidance
Don't call factories in tinker against the dev database, even `make()`. If an unsaved model is needed, use `new Model` with `forceFill`, or pass existing IDs for every foreign key. In tests this doesn't matter, because `RefreshDatabase` rolls everything back.

## Applicability and limitations
Any factory whose definition uses another factory for a foreign key.

## References
- `database/factories/MembershipFactory.php`, `database/factories/InvitationFactory.php`
- Boost guideline "Do not create models without user approval" (`CLAUDE.md`, Tinker)
