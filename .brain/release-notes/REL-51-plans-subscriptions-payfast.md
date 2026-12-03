# Release note draft: Plans, subscriptions and PayFast billing

- Created: 2026-12-03 10:25 Africa/Johannesburg
- Version/build: unversioned
- Release type: Major
- Related PR/issue:
- Commit: 633f71a (branch feature/billing)

Major: a significant new capability, and existing clients move to the Free plan's limits.

## User-visible change
- Four plans: Free, Standard, Pro and Team (ADR-33). Free allows 1 active board, Standard 3, Pro 5, Team unlimited; archived boards don't count. Free, Standard and Pro are for one person; Team allows as many people as are paid for (3 included), counting pending invitations. The Calendar comes with Standard and above. Today's reports are on every plan.
- Over a limit, nothing is removed or locked: the Boards and Members pages say why no more can be added and link to the Plan page. On Free, the Calendar page says it isn't on the plan.
- Client administrators get **Plan** in the sidebar. It shows the plan, usage against limits, the four plans, and payments. They can buy a plan monthly or yearly through PayFast, change Team's member count (PayFast charges the new amount from the next payment), and cancel (the plan runs to the end of the period paid for, then the client is on Free).
- A plan changes only when PayFast's notification confirms the payment. A failed payment gives 14 days' grace, and the client's administrators are emailed. After that the client becomes read-only: everything stays visible, and only the Plan, Support and Members pages accept changes. A banner says so on every page.
- Platform administrators get **Plans** (edit names, prices in rand, members included, limits, VAT and "On sale") and **Billing** (every client's plan, status and paid-until date, and setting a plan by hand).
- **Existing clients start on Free.** Clients with more than one active board or person keep everything but can't add more, and Free clients no longer have the Calendar.
- Planned but not built: file uploads, advanced and custom reports, the team calendar and the API. The plans include them as switches that do nothing yet.

## Security/compatibility impact
- Permissions: new gate checks from `App\Billing\PlanLimits` on creating boards, inviting people, the Calendar and reports. New middleware `EnsureClientIsWritable` on client routes. New routes `client.plan.*` (client administrators), `admin.plans.*`, `admin.billing.index` and `admin.clients.plan.update` (platform administrators). `POST /payfast/notify` sits outside sign-in, CSRF and the client routes, and is limited to 60 requests a minute. A notification changes nothing unless it passes four checks: the signature with the passphrase, a PayFast source address, the amount, and PayFast's own confirmation. Card details never reach i2wT. `payfast` is now a reserved client slug.
- Migrations: new tables `plans` (seeded with the four plans; paid plans off sale with no price), `subscriptions` and `payments`. Run `php artisan migrate --force` on deploy.
- Configuration (build or deploy steps): new `.env` settings `PAYFAST_MERCHANT_ID`, `PAYFAST_MERCHANT_KEY`, `PAYFAST_PASSPHRASE`, `PAYFAST_SANDBOX` and `PAYFAST_VERIFY_SOURCE`. Online payment stays off until they are set. The daily `i2wt:billing` (02:30) needs `php artisan schedule:run` every minute (KN-20; `docs/Installation_on_server.md` section 18). Rebuild the front-end assets (part of the image build).
- Browser storage: none.
- API clients or integrations: PayFast hosted checkout, notifications and subscriptions API, written as our own client with no new dependency. The frequency codes, amounts in cents for updates, and recurring and cancellation notifications are unconfirmed until a sandbox run (KN-21).

## Validation
Committed on branch feature/billing and fast-forwarded into main on 2026-12-03 (main at c97863f). Pushed to origin on 2026-12-03; not deployed yet. Full suite passed locally: 748 tests. The new tests are `tests/Feature/Client/PlanLimitsTest.php`, `tests/Feature/Client/PlanControllerTest.php`, `tests/Feature/PayFastNotificationTest.php`, `tests/Feature/RunBillingTest.php`, `tests/Feature/Admin/PlanControllerTest.php` and `tests/Feature/Admin/BillingControllerTest.php`. Five existing test files now put their client on Team (`ClientFactory::onPlan`), and `tests/Feature/SetCurrentClientTest.php` covers the new client routes.

PayFast was faked in the tests; no sandbox payment has been made. On 2026-12-03, Chromium (Playwright) was run against throwaway fixture data at desktop and phone widths. An administrator set Standard's price on Admin → Plans. The Free client's Plan, Boards and Members pages showed the limits, and its Calendar answered 403 with the plan message. Setting the client to Team on Admin → Billing opened the Calendar. There were no page errors. That check found the Team card showing "0 boards" instead of "Unlimited boards", which was fixed and covered by a test before this commit. The fixture data was deleted and the local Standard price reset.

## Customer release note (draft)
**New: plans for every team size**
i2wT now has four plans. Free is for one person with one board. Standard and Pro add more boards and the Calendar. Team gives unlimited boards and your whole team, paid per member with the first three included. Administrators can choose a plan and pay securely through PayFast on the new Plan page.

Moving to a smaller plan never deletes anything. If a payment fails, you have 14 days to sort it out before your boards become read-only.
