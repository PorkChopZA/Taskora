# Release note draft: Invitations, members and client pages (Phase 2)

- Created: 2026-11-27 19:50 Africa/Johannesburg
- Version/build: unversioned
- Release type: Major (Taskora becomes multi-tenant: people now work inside clients)
- Related PR/issue:
- Commit: f63a575 (branch feature/phase-2-invitations)

## User-visible change
- **Platform administrators** can invite a client's administrator by email from the client's page in **Platform → Clients**, see its administrators and pending invitations, and revoke an invitation. They can open any client, even a suspended one.
- **Invitation emails** contain a link that works once and expires after 7 days. Opening it, someone new creates an account (name and password); someone with an account signs in first; someone signed in with a different email is told to sign out. Used, replaced, cancelled or expired links, and links to suspended or deleted clients, show "This invitation is no longer valid".
- **Client administrators** get a **Members** page: invite people as Member or Administrator, resend or revoke invitations, change roles, and remove people. A client always keeps at least one administrator.
- **Client pages** live at `/{client-slug}`, for example `/acme-design`. Each client's home page shows the dashboard preview (still sample data). The sidebar shows the current client with a **Switch** button.
- **After sign-in**, `/dashboard` lists your clients; if you're in exactly one, it opens it straight away.
- **Suspension now takes effect**: members of a suspended client see "<name> is suspended" and can't open its pages.

## Security/compatibility impact
- Permissions: client pages require membership; anyone else gets 404, so other clients' addresses aren't confirmed. Members page and invitation actions require the client's Administrator role (`manage-members` gate) or platform administrator. Memberships and invitations from another client in a URL give 404.
- Migrations: new `memberships` and `invitations` tables. Run `php artisan migrate`. Run on the local `taskora_dev` on 2026-11-27.
- Configuration (build or deploy steps): rebuild front-end assets. Mail must be configured, because invitations are sent by email straight away (not queued, so the plain token never lands in the jobs table). Development uses Mailpit (REL-8).
- Browser storage: none new.
- API clients or integrations: none.

## Validation
Committed on branch `feature/phase-2-invitations` (from `feature/phase-1-clients`). Not pushed, merged or deployed.
`php artisan test`: 134 passed (391 assertions), 70 of them new. They include an isolation test for every client route, with a guard test that fails when a client route is added without one. Pint passed.
Run end to end against the running app with real email through Mailpit: the platform admin invited owner@acme.test to Acme Design; the email arrived with a working link; the invitee created an account and landed on `/acme-design`; the link then answered 404; the new administrator invited aisha@acme.test as a member, who accepted; the member got 403 on Members and 404 on `/karoo`; suspending Acme Design showed the member the suspended page, and restoring it let them back in. Screenshots of the members page, the invitation page, the client switcher and the client home matched the theme. These test accounts (owner@acme.test, aisha@acme.test) remain in the local dev database.
Implementation notes against the ADRs: the current client is carried by the route parameter and `URL::defaults` (KN-6), not bound separately in the container as ADR-5 describes; the `BelongsToClient` trait moves to Phase 3 (plan updated).
Not reviewed in a PR.
Update 2026-11-27 20:15 Africa/Johannesburg: merged into `main` by fast-forward to 4753dda and pushed to GitHub, at Charl's request. No pull request or review. The full suite passed (247 tests) on that commit before the merge.

## Customer release note (draft)
**Invite your team**

Taskora now works in clients: each company or team has its own space at its own web address. Your administrator invites you by email; open the link to create your account and join. Administrators can invite more people, choose who else can manage the client, and remove people who have left.
