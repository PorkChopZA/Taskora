# Release note draft: Platform administrators can manage clients (Phase 1)

- Created: 2026-11-27 19:38 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor (new feature)
- Related PR/issue:
- Commit: 4a2b5f2 (branch feature/phase-1-clients)

## User-visible change
Platform administrators get a new **Platform → Clients** section in the sidebar (other users don't see it). There they can:
- see every client, with its web address (`/slug`), status and creation date;
- create a client with a name and a slug (left empty, the slug comes from the name);
- rename a client or change its slug;
- suspend a client, and restore it later. Nothing is deleted.

Slugs must be 3 to 40 lowercase letters, numbers and single hyphens, can't be used twice (even by a deleted client), and can't be one of Taskora's own paths such as `admin` or `dashboard`.

Suspension is recorded and shown, but it has no effect yet. From Phase 2, members of a suspended client won't be able to open its pages.

Times show in UTC for now (for example the suspension time), labelled as such.

## Security/compatibility impact
- Permissions: `/admin/*` requires the `manage-clients` gate (platform administrators only, ADR-6). Others get 403, guests are sent to sign in. `suspended_at` and `created_by` can't be set from the form.
- Migrations: new `clients` table (`2026_11_27_173453_create_clients_table`). Run `php artisan migrate`. Run on the local `taskora_dev` on 2026-11-27.
- Configuration (build or deploy steps): rebuild front-end assets (`npm run build`).
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed on branch `feature/phase-1-clients` (from `feature/phase-0-foundations`). Not pushed, merged or deployed.
`php artisan test`: 64 passed (191 assertions), including 37 new client tests. Pint passed.
Against the running app as `admin@example.com`: created three clients (Acme Design, Karoo Hardware, Bayside Books; they remain in the local dev database), the empty slug became `acme-design`, the slug `admin` was refused with "That slug is reserved by Taskora. Choose another.", Bayside Books was suspended. `test@example.com` got 403 on `/admin/clients`. Screenshots of the list, edit and error states matched the theme.
Not reviewed in a PR.
Update 2026-11-27 20:15 Africa/Johannesburg: merged into `main` by fast-forward to 4753dda and pushed to GitHub, at Charl's request. No pull request or review. The full suite passed (247 tests) on that commit before the merge.

## Customer release note (draft)
None needed yet. Clients can't use anything until invitations arrive in Phase 2.
