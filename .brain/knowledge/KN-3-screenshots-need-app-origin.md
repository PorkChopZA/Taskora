# Knowledge: Page screenshots must load from the app's origin, or Inter falls back to a system font

- Date/time: 2026-11-27 19:20 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Validation status: Tested

## Context
Checking the dashboard-ui theme (ADR-4) with headless Chrome (`zenika/alpine-chrome:124`). The dashboard needs a signed-in session, so its HTML was saved with curl and rendered from a local file.

## Finding
`@fonts` (laravel-vite-plugin `bunny()`) writes an inline `@font-face` block with root-relative URLs (`/build/assets/inter-*.woff2`). Rendered from `file://`, those URLs don't resolve, so the page falls back to a system font and loses the 600 and 700 weights. The same HTML served from `http://localhost:8083` renders Inter correctly.

## Resolution or guidance
To screenshot a signed-in page: sign in with curl, save the page HTML, copy it into `public/` for a moment, screenshot `http://localhost:8083/<file>.html` with `docker run --rm --network host zenika/alpine-chrome:124 --no-sandbox --screenshot ...`, then delete the copy. Don't judge typography from a `file://` render.

## Applicability and limitations
Only affects local screenshots and file previews. Real browsers on the app's origin are not affected.

## References
- `resources/views/components/layouts/app.blade.php` (`@fonts`)
- `vite.config.js` (`bunny('Inter', ...)`)
- see ADR-4
