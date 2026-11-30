# ADR: Build the Taskora app UI with Blade components in the dashboard-ui theme

- Created: 2026-11-27 19:10 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted (Primary colour and logo superseded by ADR-28)
- Supersedes: None

## Context
Charl asked for the design in `github.com/kartikk-k/dashboard-ui` to be analysed and implemented in Taskora, reusing existing components, following existing conventions, adding no unnecessary dependencies, and leaving unrelated functionality alone. The source was fetched with the GitHub CLI (`gh api repos/kartikk-k/dashboard-ui/...`) on 2026-11-27.

**The source**
- A Next.js 13 app ("Githr", an HR dashboard): React, Tailwind v3, framer-motion, `iconsax-react`, zustand and `mxcn`. There is no Figma file. `public/preview.png` is the reference frame. It is a 1920×967 screenshot at 150% zoom: the sidebar measures 360px in the image and is `w-60` (240px) in the code, so dimensions come from the code.
- The repository has **no licence** (`licenseInfo: null`). Its code, avatars, logos and icons are not reused. Only the visual language is followed, and the markup is written from scratch.

**Frame structure and layout**
- A grid of a 240px sidebar and fluid content. The content is capped at `max-width: 1440px` and centred.
- Sidebar: white, sticky, full height, with a right border. From the top: a logo block 90px high (a 40px gradient circle with a violet outline, the name in 14px bold, a 12px subtitle), a divider, the nav list (`pt-6`, `space-y-2`, items `px-6 py-2`, a 16px icon with `gap-2`, 12px medium text, active item in primary, `hover:px-8` slide), then at the bottom Settings and Support, a divider and the user block (36px avatar, name 14px semibold, email 12px, chevron).
- Top bar: `--h-nav` 90px, `p-4 md:p-6`, with leading content (40px avatar, name, "Welcome back") and actions on the right (32px icon buttons, an outline button, a primary button), then a divider `mx-2`.
- Content: `p-4 md:p-6`, cards in a masonry of CSS columns (1 / 2 / 3 at `sm` / `lg`) with a 16px gap and `break-inside-avoid`.
- Below `md` the sidebar becomes a slide-in drawer over a `black/60` backdrop, opened from a top-bar button.

**Typography:** Inter throughout. Card titles, nav names and people's names are 14px medium. Captions, buttons and nav items are 12px. A custom `xxs` size of 10px is used for chips. Page headings are 14px semibold. The time tracker display (`00 : 00 : 00`) is the only large text.

**Colours**

| Use | Value |
|---|---|
| Primary | `#7B6CF0` |
| Primary soft (secondary bars) | primary at 60% |
| Logo gradient and outline | violet-500 to violet-400, violet-300 outline |
| Headings and names | gray-800 |
| Body and icons | gray-500 |
| Section labels | gray-400 |
| Borders and dividers | gray-200 |
| Hover and segmented-control track | gray-100 |
| Warning chip | orange-100 background, orange-400 text |
| Page and cards | white; cards are outlined, with no shadow |

**Spacing and dimensions:** cards are `rounded-2xl` (16px) with `p-3`, a 1px border and a header row (an 18px icon, the title, a small outline button), then a divider with `my-4`. Buttons are 32px high (`h-8`), `rounded-lg`, `px-2`, with 12px text; card-header buttons are `px-2 py-1`. Avatars are 36–40px, or 20px with a white outline in stacks.

**Reusable components in the source:** Card (header, divider, body), PrimaryButton, OutlineButton, IconButton, Chip, Tabs (segmented control), ToggleSwitch, Table, Sidebar with nav items, PageNavbar (left and right slots), PageContent, RadialProgress and an avatar stack.

**How it fits Taskora**
- Taskora is Laravel 13 with Blade, Tailwind v4 through `@tailwindcss/vite`, fonts through `bunny()` in `vite.config.js`, and no JS framework. ADR-2 added `components/layouts/app` and `components/layouts/guest`, a sign-in page, and a placeholder `/dashboard` (a top bar with "Sign out"). There is no task data model yet.
- posbiz, Charl's sister project, already implemented this theme in Blade (posbiz ADR-2, commit 011cc74): `@theme` tokens; anonymous components `layouts/portal`, `portal/sidebar`, `portal/nav-item`, `card`, `button`, `chip`, `avatar`, `tabs`, `tab-panel`, `radial-progress` and `icon` (Heroicons v2.1.5 paths inlined, MIT); and a small vanilla script for the drawer and tabs. No new packages.

## Options considered
1. **Bring posbiz's Blade components and tokens into Taskora, adapted for a task app.**
   - Advantages: no new dependencies; already a faithful match to the design; the same component names and conventions as posbiz; server-rendered and covered by feature tests.
   - Disadvantages: the components are copied, not shared, so a fix in one repo has to be repeated in the other. The framer-motion animations are dropped (CSS transitions only).
2. **Write new Blade components from scratch for Taskora.**
   - Advantages: no history from another project.
   - Disadvantages: the same result with more work, and two different implementations of one theme to maintain.
3. **Port the source as-is: Inertia and React with framer-motion and `iconsax-react`.**
   - Advantages: closest to the original's animations.
   - Disadvantages: adds React, Inertia, framer-motion, zustand, an icon pack and `mxcn`; the source is unlicensed, so it can't be copied anyway; a second rendering stack would sit next to the Blade sign-in.

## Decision
Proposed: option 1.

- Tokens go in `@theme` in `resources/css/app.css`, named as in posbiz: `primary`, `brand-from`/`brand-to`/`brand-ring`, `ink`/`ink-muted`/`ink-subtle`, `line`, `surface-muted`, the `warning`/`danger`/`success` pairs, `--text-xxs`, `--radius-card`, `--spacing-nav` and `--spacing-sidebar`. Views use token utilities, not hex values.
- Inter (400, 500, 600, 700) replaces Instrument Sans as `--font-sans`, through `bunny()`.
- Components (anonymous Blade, under `resources/views/components/`): `layouts/app` (existing), a new `layouts/dashboard` for the signed-in shell (sidebar, top bar with `leading` and `actions` slots, content), `sidebar/nav` and `sidebar/nav-item`, `card`, `button`, `chip`, `avatar`, `tabs`, `tab-panel`, `radial-progress` and `icon`.
- The sidebar shows Taskora's navigation: Dashboard (live), and My tasks, Projects, Calendar, Teams and Reports as dimmed "coming soon" items, as the source does for unbuilt pages; then Settings and Support. The bottom user block shows the signed-in user's name and email with a "Sign out" button, replacing the current top-bar sign-out.
- `/dashboard` uses the new shell. The top bar shows the user's avatar (initials), name and "Welcome back". The cards follow the source layout re-themed for tasks (for example "Tasks this week", "Time tracker", "Notes", "Team status", "Current project"). Because there is no task data model yet, every card holds clearly marked **sample data**, to be replaced as features land.
- The guest sign-in page keeps its layout but switches to the theme tokens (Inter, primary, ink, line, card radius), so the app looks like one product.
- The drawer and tabs use posbiz's small vanilla script in `resources/js/app.js`. No new npm or Composer packages.
- Sign-in behaviour, routes and middleware from ADR-2 are not changed.

## Consequences
Taskora gets the full theme and a component kit with no new dependencies, consistent with posbiz. The components exist in both repos and can drift. The dashboard shows sample content until real task features exist; it must stay clearly marked so nobody mistakes it for real data. Changing Tailwind classes needs a rebuild with a Node container (KN-2).

## Approval and evidence
Approved by Charl on 2026-11-27 (Claude Code session, answers "Approve" and "Marked sample data").
Implemented in: commit 3aed1da (branch feature/dashboard-ui-theme, see REL-6). Tests: tests/Feature/DashboardTest.php, tests/Feature/AuthenticatedSessionControllerTest.php.
