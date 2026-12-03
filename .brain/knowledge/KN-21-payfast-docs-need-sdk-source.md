# Knowledge: PayFast's developer docs can't be fetched as text; its PHP SDK source is the readable reference

- Date/time: 2026-12-03 09:51 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Validation status: Observed

## Context
Planning PayFast subscriptions for i2wT billing (ADR-33). The integration details had to be checked before the design.

## Finding
- `https://developers.payfast.co.za/docs` and `/api` answer HTTP 200 with only the text "PayFast Developer Documentation". The content is rendered by JavaScript, so a plain fetch gets nothing.
- PayFast's official PHP SDK (`github.com/Payfast/payfast-php-sdk`, code under `lib/`, not `src/`) shows the following:
  - Hosts: `https://www.payfast.co.za` (live) and `https://sandbox.payfast.co.za`. The form posts to `/eng/process`. Notifications (ITNs) are confirmed by POSTing them back to `/eng/query/validate`, which answers `VALID`.
  - API: `https://api.payfast.co.za/subscriptions/{token}/fetch` (GET), `/pause` and `/unpause` and `/cancel` (PUT), `/update` (PATCH; the SDK validates `amount`, `cycles`, `frequency`, `run_date`), and `/adhoc` (POST). Sandbox adds the query `testing=true`, which is not signed. Headers: `merchant-id`, `version: v1`, `timestamp` (`Y-m-d\TH:i:sO`), `signature`.
  - Form signature: MD5 of `key=urlencode(trim(value))` pairs joined by `&`, in the order the fields are sent, empty values left out, with `passphrase` added last. Subscriptions require a passphrase.
  - API signature: headers, query and body plus `passphrase`, sorted by key, then MD5 of the same encoding.
  - ITN checks: the signature (over the posted fields in posted order, up to `signature`, plus the passphrase); the source host (`www`, `sandbox`, `w1w` and `w2w.payfast.co.za`, resolved to IPs); `amount_gross` within 0.01 of the expected amount; and the server confirmation.
  - The SDK lists the subscription form fields `subscription_type`, `billing_date`, `recurring_amount`, `frequency` and `cycles`.
- Not shown by the SDK: the values of `frequency` and `subscription_type`, the full ITN field list, and whether an ITN arrives for every recurring charge and for cancellations. The SDK checks the source through the `Referer` header; checking the connecting IP is stricter.

## Resolution or guidance
Use the SDK source, not the docs site, as the readable reference. Confirm the unshown items against the sandbox before relying on them, and update this note to Tested. The SDK is not a dependency of i2wT: its subscription service references an undefined constant (`TOKEN_MISSING`), and its form signature URL-encodes the passphrase twice.

## Applicability and limitations
SDK code read on 2026-12-03 (master branch). PayFast's servers are the authority; the SDK may lag behind them.

## References
- `https://github.com/Payfast/payfast-php-sdk`: `lib/Auth.php`, `lib/Request.php`, `lib/PayFastPayment.php`, `lib/PaymentIntegrations/CustomIntegration.php`, `lib/PaymentIntegrations/Notification.php`, `lib/Services/Subscriptions.php`
- ADR-33
