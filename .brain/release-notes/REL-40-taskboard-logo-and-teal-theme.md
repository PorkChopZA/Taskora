# Release note draft: Taskboard logo and a teal theme

- Created: 2026-11-30 20:39 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor
- Related PR/issue: ADR-28
- Commit: c96ed2e (branch main)

## User-visible change
- The Taskboard logo replaces the violet circle in the sidebar and on the sign-in pages.
- The browser tab shows the logo (SVG favicon; the old `favicon.ico` stays as the fallback for now).
- Emails show the logo above the app name, and their buttons are teal.
- The app's primary colour changes from violet (`#7B6CF0`) to teal (`#0f766e`): buttons, links, active menu items, focus rings and the default board colour.

## Security/compatibility impact
- Permissions: none.
- Migrations: none.
- Configuration (build or deploy steps): rebuild the images so the new CSS and public files are included. Emails load the logo from `APP_URL`/images/taskboard-logo-email.png, so `APP_URL` must be the public address.
- Browser storage: none.
- API clients or integrations: none.

## Validation
Full suite passed locally (586 tests), including a new test in `tests/Feature/CardAssignedMailTest.php` that the email header has the logo and a teal button. Not checked in a browser or an email program.

Known gap: the logo's "T" is live text in the Segoe Script font. The email PNG was rendered without it, and browsers without Segoe Script show a different font for the T in the sidebar and tab icon. Fix: convert the T to a path in Inkscape, then regenerate `public/images/taskboard-logo.svg`, `public/favicon.svg`, the email PNG and `favicon.ico`.

## Customer release note (draft)
Taskboard has a new logo and a fresh teal look.
