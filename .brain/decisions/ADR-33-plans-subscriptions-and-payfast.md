# ADR: Plans, client subscriptions and PayFast recurring billing

- Created: 2026-12-03 09:55 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted (option 4 superseded by ADR-34)
- Supersedes: None (narrows ADR-32: reports become a plan feature as well as a per-member grant)

## Context
Charl asked for billing similar to i2wS's (i2wS ADR-22, ADR-23, ADR-28), with four plans and no storage limits on any plan:

| | Free | Standard | Pro | Team |
|---|---|---|---|---|
| Boards | 1 | 3 | 5 | Unlimited |
| File uploads | No | Yes | Yes | Yes |
| Calendar | No | Yes | Yes | Member and team calendar |
| Reports | Basic | Basic | Advanced | Advanced and custom |
| Team members | 1 person | 1 person | 1 person | Per member; first 3 included |
| API for DevOps integrations | No | No | No | Yes |
| Support | Yes | Yes | Yes | Yes |

Answers on 2026-12-03 (Claude Code session):
- Free, Standard and Pro are for **one person**. Inviting others needs Team.
- **Basic reports** are today's two reports (Completed cards and Open cards, with CSV; ADR-32). Advanced and custom reports are new reports still to be designed.
- **Existing clients start on Free.**
- **PayFast is integrated now**, not just prepared for.

How i2wS does it: plans in a `plans` table with prices in cents and a JSON `limits` column that admins edit; subscriptions with a status (`trialing`, `active`, `past_due`, `read_only`, `cancelled`), a 14-day grace period and a daily `i2ws:billing` job; one `PlanLimits` class as the only place that checks limits; admin Plans and Billing pages; a `PaymentProvider` interface without an implementation. Nothing is deleted because of billing.

Differences in i2wT: the paying unit is the **client** (the tenant, ADR-5), not a user; there is nothing to store per user, so seats are simply the client's memberships. Abilities stay gates and policies (ADR-6). No new Composer dependency without approval (CLAUDE.md). The server runs no scheduler yet (KN-20). PayFast details come from its PHP SDK source; some still need the sandbox (KN-21).

## Options considered
1. **Where plans live.**
   - (a) A `plans` table with a JSON `limits` column, as in i2wS. Advantages: prices and limits change on an admin page without a deploy; proven in i2wS. Disadvantages: limit keys are strings and need tests.
   - (b) A PHP enum with fixed limits. Advantages: typed, simple. Disadvantages: every price or limit change is a deploy.
2. **PayFast integration.**
   - (a) Our own small client (`App\Billing\PayFast`): form fields and signature, ITN validation, and the four subscription API calls, using Laravel's HTTP client. Advantages: no new dependency; about 200 lines; fully tested with faked HTTP. Disadvantages: we maintain the signature code.
   - (b) The `payfast/payfast-php-sdk` package. Advantages: maintained by PayFast. Disadvantages: new dependency; the code read on 2026-12-03 has bugs (undefined constant, passphrase encoded twice, KN-21) and reads `$_SERVER` directly.
3. **Changing plan or member count while subscribed.**
   - (a) **Plan changes go through a new PayFast checkout** (the old PayFast subscription is cancelled after the new one's first payment arrives). **Member changes on Team update the amount** of the existing subscription through the API, from the next charge. Advantages: the client always pays for the plan they use; no proration maths. Disadvantages: an upgrade mid-month starts a new billing date.
   - (b) Every change updates the amount through the API. Advantages: one billing date. Disadvantages: an upgrade is used free until the next charge; depends entirely on the update API, which is unconfirmed (KN-21).
4. **A client over its plan's limits** (an existing client moved to Free with 4 boards and 6 members, or a downgrade):
   - (a) Nothing is removed or locked. They can't create boards or invite people until they are within the limit; plan-only features (Calendar) are hidden. Advantages: matches i2wS's "billing never deletes"; no surprise lockouts for existing clients. Disadvantages: an over-limit Free client keeps using what it already has.
   - (b) Over-limit clients become read-only until within the limit. Advantages: a strong reason to upgrade. Disadvantages: every existing multi-person client would be locked on release day.

## Decision
1a, 2a, 3a, 4a.

**Data**
- `plans`: `code` (`free`, `standard`, `pro`, `team`), `name`, `price_monthly_cents`, `price_yearly_cents`, `price_per_member_monthly_cents`, `price_per_member_yearly_cents`, `included_members`, `currency` (ZAR), `prices_include_vat`, `limits` (JSON), `is_active`, `sort_order`.
- Limit keys: `max_boards` (null = unlimited), `max_members` (null = unlimited; 1 on Free/Standard/Pro), `file_uploads`, `calendar`, `team_calendar`, `reports` (`basic`, `advanced`, `custom`), `api`. A missing key means "not included" (i2wS KN-27: never `?? 0` on a nullable limit).
- `subscriptions` (client-owned, ADR-5): `client_id`, `plan_id`, `billing_period` (`monthly`, `yearly`), `members` (paid seats on Team, at least the included 3), `status` (`pending`, `active`, `past_due`, `read_only`, `cancelled`), `current_period_ends_at`, `grace_ends_at`, `cancelled_at`, `payfast_token`, `payfast_payment_id`, timestamps. A client has at most one live subscription; no live subscription means Free.
- `payments`: every ITN we accept (`client_id`, `subscription_id`, `pf_payment_id`, `m_payment_id`, `payment_status`, `amount_gross_cents`, `received_at`, raw fields without card data). `pf_payment_id` is unique, so a repeated ITN is ignored.

**Limits**
- `App\Billing\PlanLimits` is the only place that answers plan questions: `planFor(Client)`, `canCreateBoard`, `canAddMember` (memberships plus open invitations against `max_members`, or the paid `members` on Team), `has(Client, feature)`, `reportsLevel`.
- Gates use it: `BoardPolicy::create`, inviting members, the Calendar route and sidebar item, the Reports (`view-report` also needs `reports` ≥ basic; ADR-32's per-member grants still apply on top). Refusals explain the limit and link to the Plan page.
- Over the limit (4a): existing boards, members and invitations stay; creating more is refused. Downgrades apply at once for features and limits; data is never deleted.
- Platform administrators and their clients are not exempt; an administrator can set any client's plan by hand (with or without PayFast).

**PayFast (2a, 3a)**
- `App\Billing\PayFast` builds the signed checkout form (`subscription_type`, `recurring_amount`, `frequency`, `billing_date`, `cycles` 0, `m_payment_id` = our subscription ID, `notify_url`), validates ITNs (signature with passphrase, source IP of PayFast's hosts, amount, server confirmation at `/eng/query/validate`), and calls `fetch`, `cancel` and `update` on the subscriptions API. Settings `PAYFAST_MERCHANT_ID`, `PAYFAST_MERCHANT_KEY`, `PAYFAST_PASSPHRASE`, `PAYFAST_SANDBOX` live in `.env` only.
- Checkout: a client administrator picks a plan, period and (Team) member count on **Settings → Plan**; we create a `pending` subscription and send them to PayFast. The **ITN**, not the return page, activates it. The previous subscription is cancelled through the API once the new one is active.
- Each recurring payment's ITN moves `current_period_ends_at` on. A failed or missing payment makes the subscription `past_due` with a 14-day grace (i2wS ADR-22); after grace it becomes `read_only` (boards readable, no changes), and a cancellation falls back to Free. A daily `i2wt:billing` command handles grace and missed renewals, which needs the scheduler set up on the server (KN-20).
- Team member count: raising it above the paid seats updates the PayFast amount from the next charge (3a); members can't be invited beyond the paid seats.
- `POST /payfast/notify` is outside `auth` and CSRF, rate-limited, logs refusals without card data, and always answers 200 once the request is recorded.

**Pages**
- Client administrators: **Settings → Plan** (current plan, usage against limits, compare plans, change plan, member seats, cancel, payment history). Members don't see billing.
- Platform administrators: **Plans** (edit names, prices and limits; audited) and **Billing** (every client's plan, status and payments; set a plan by hand).

**Periods, prices and failed payments** (answers on 2026-12-03)
- Clients choose monthly or yearly billing. Yearly prices are set separately on the Plans page; the suggested default is ten months.
- Prices are set later on the Plans page. Paid plans are seeded inactive with no price; checkout for a plan stays off until a platform administrator sets its prices and makes it active.
- After the 14-day grace period, an unpaid subscription becomes read-only, as in i2wS.

**Release**
- Migration: plans seeded; existing clients get no subscription, so they are on Free. Clients over Free's limits keep everything (4a) but lose Calendar and can't add boards or people. Client administrators should be told before release.
- Not built now, only flagged in the plans: file uploads, advanced and custom reports, the team calendar, and the API. Each gets its own ADR when built.

## Consequences
Clients pay through PayFast and plans gate boards, people, Calendar and Reports from data that administrators can edit. Nothing is deleted because of billing. The PayFast ITN must reach the live server, so local development tests it with faked requests; a sandbox run against the live URL confirms the unknowns in KN-21 before launch. The server needs `schedule:run` (KN-20) for grace periods to end on time.

## Approval and evidence
Approved by Charl on 2026-12-03 (Claude Code session, answers "Approve as drafted", "Monthly and yearly", "Set later on Plans page", "Read-only").
Implemented in: commit 633f71a (branch feature/billing, see REL-51). Tests: `tests/Feature/Client/PlanLimitsTest.php`, `tests/Feature/Client/PlanControllerTest.php`, `tests/Feature/PayFastNotificationTest.php`, `tests/Feature/RunBillingTest.php`, `tests/Feature/Admin/PlanControllerTest.php`, `tests/Feature/Admin/BillingControllerTest.php` (full suite on that commit: 748 passed on 2026-12-03). Not yet checked against the PayFast sandbox (KN-21).
