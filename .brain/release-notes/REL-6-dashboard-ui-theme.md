# Release note draft: New look for Taskora, with a dashboard preview

- Created: 2026-11-27 19:18 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor (new design and dashboard layout; sign-in behaviour unchanged)
- Related PR/issue:
- Commit: 3aed1da (branch feature/dashboard-ui-theme)

## User-visible change
Taskora has a new look, based on the dashboard-ui design (ADR-4): violet accent, Inter font, outlined cards.

- After signing in you see a sidebar on the left, with the Taskora logo, navigation, and your name and email at the bottom. Dashboard is the only working item. My tasks, Projects, Calendar, Teams, Reports, Settings and Support are shown dimmed as "coming soon".
- **Sign out** has moved from the top bar to the button next to your name at the bottom of the sidebar.
- The dashboard greets you by name and shows seven cards: Tasks completed, Sprint progress, Team activity (with Overview, Comments and Mentions tabs), Time tracker, My tasks, Team status and Current project. **All of it is sample data**, and a banner at the top says so. The buttons on the cards don't do anything yet.
- On a phone, the sidebar is hidden behind a menu button in the top bar.
- The sign-in page works as before, in the new colours and font.

## Security/compatibility impact
- Permissions: none changed. `/dashboard` still requires sign-in (ADR-2).
- Migrations: none.
- Configuration (build or deploy steps): front-end assets must be rebuilt (`npm run build`), because the font changed to Inter and new styles were added (KN-2). No new npm or Composer packages.
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed on branch `feature/dashboard-ui-theme` (branched from `feature/project-brain`). Not pushed, merged or deployed.
`php artisan test`: 20 passed (62 assertions). Pint passed.
Screenshots with headless Chrome against http://localhost:8083 (desktop 1440×960, sign-in 1280×800, phone 390×844) matched the design's layout, type and colours (KN-3). The phone drawer and the tab switching were not clicked through in a browser; the script is the same one posbiz uses.
Components added beyond ADR-4's list: `brand-mark` (the logo circle, shared by the sidebar and sign-in page).
ADR-4 approved by Charl on 2026-11-27. Not reviewed in a PR.
Update 2026-11-27 19:20 Africa/Johannesburg: merged into `main` by fast-forward to 130268e and pushed to GitHub, at Charl's request. No pull request or review.

## Customer release note (draft)
**A fresh new look**

Taskora has a cleaner, brighter design. After you sign in, your dashboard gives an overview of tasks, time, your team and your current project, and the menu on the left takes you around the app. To sign out, use the button next to your name at the bottom of the menu.

The dashboard currently shows example content while we build the features behind it.
