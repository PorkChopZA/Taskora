# ADR: Outside comment requests become a plan feature

- Created: 2026-12-04 11:14 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: ADR-38 (only its rule that every plan gets outside comment requests)

## Context
ADR-38 gave outside comment requests to every plan. Charl changed his mind: they should be a plan feature that platform administrators turn on and off per plan, "just like file uploads" (ADR-36, ADR-33).

File uploads work like this: a `file_uploads` key in the plan's limits, a tick box on the admin Plans page, `PlanLimits::has()` checked before adding, an explanation with a link to the Plan page when the plan doesn't include it, and existing files still reachable after a downgrade (data is never deleted, ADR-33).

## Options considered
1. **A new `outside_comments` plan feature, handled exactly like `file_uploads`.**
   - Advantages: one familiar pattern; platform administrators control it from the Plans page.
   - Disadvantages: none beyond a data migration of the plans' limits.
2. **Tie it to `file_uploads`.**
   - Advantages: no new setting.
   - Disadvantages: two unrelated features could never be sold separately.

## Decision
Option 1.
- New feature key `outside_comments` in `Plan::LIMITS`, with an "Outside comments" tick box on the admin Plans page.
- Existing plans start with the same value as their `file_uploads`: off on Free, on for Standard, Pro and Team. Platform administrators can change it.
- Sending a request needs the feature. Without it, the card's Comments tab says the plan doesn't include it and links client administrators to the Plan page.
- After a downgrade, links already sent keep working until they expire, the recipient can still comment once, and requests can still be revoked. Only new requests are refused.
- The plan cards on the landing page and the Plan page list "Comments from people outside your team" for plans that include it.

## Consequences
- Outside comments become a reason to upgrade from Free.
- Every other part of ADR-38 is unchanged.

## Approval and evidence
Approved by Charl on 2026-12-04 (Claude Code session: "I want the ability to enable external comments to be a feature to be turned on just like file uploads"). The defaults per plan follow file uploads, as that request asked.
Implemented in commit c1056d1 (branch feature/outside-comment-requests, fast-forwarded into main; see REL-62). Tests: tests/Feature/Client/CardCommentRequestControllerTest.php, tests/Feature/CommentRequestPageControllerTest.php, tests/Feature/Admin/PlanControllerTest.php.
