# Release note draft: Set a client's plan from its admin page

- Created: 2026-12-03 10:43 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor
- Related PR/issue:
- Commit: c313510 (branch feature/billing)

## User-visible change
- Platform administrators see a **Plan** card on each client's admin page (Admin → Clients → the client). It shows the current plan, its status, and how it is paid (PayFast monthly or yearly with the paid-until date, by hand, or no paid plan). It also shows active boards and people against the plan's limits.
- The card has a form to set the plan and Team's member count by hand (ADR-33). It works like the Admin → Billing page: no end date and no charge, and Free removes the paid plan without deleting anything. When the client pays through PayFast, the card warns that setting a plan stops PayFast charging them.

## Security/compatibility impact
- Permissions: none new. The form uses the existing `admin.clients.plan.update` route, which only platform administrators can reach.
- Migrations: none.
- Configuration (build or deploy steps): rebuild the front-end assets (part of the image build).
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed on branch feature/billing and fast-forwarded into main on 2026-12-03 (main at c97863f). Pushed to origin on 2026-12-03; not deployed yet. Full suite passed locally: 750 tests. New cases are in `tests/Feature/Admin/BillingControllerTest.php`: the client page shows and sets the plan, and warns about PayFast. A debug line left in `tests/Feature/Client/PlanControllerTest.php` by REL-51 was removed. On 2026-12-03 the card was checked in Chromium (Playwright) against throwaway `i2wt:browser-fixture` data. Setting the client to Team with 8 members returned to the client page with the plan, "Set by hand." and "1 of 8" people shown, and no page errors. The fixture data was deleted afterwards.

## Customer release note (draft)
None: this is for platform administrators only.
