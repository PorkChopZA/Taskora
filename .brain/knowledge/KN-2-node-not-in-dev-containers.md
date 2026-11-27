# Knowledge: Node is not available, so assets are built with a throwaway Node container

- Date/time: 2026-11-27 19:02 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Validation status: Tested

## Context
Building the sign-in page (ADR-2), the first Taskora view that uses `@vite` without a guard. posbizcore records the same finding in its own KN-2.

## Finding
- `node` and `npm` are not on the host PATH, and the `app` image (`docker/php/Dockerfile`) has no Node.
- `public/build/` is ignored by git. Until `public/build/manifest.json` exists, any page that uses `components/layouts/app.blade.php` fails with a Vite manifest error.

## Resolution or guidance
- Build from the repo root with:
  `docker run --rm --user "$(id -u):$(id -g)" -e HOME=/tmp -v "$PWD":/app -w /app node:22-alpine sh -c 'npm install --ignore-scripts && npm run build'`
  This worked on 2026-11-27 (Vite build in under a second; the page then loaded its CSS on port 8083).
- Rebuild after changing Tailwind classes in views, or the new classes won't appear.
- `tests/TestCase.php` calls `withoutVite()` in `setUp()`, so tests don't need a build.

## Applicability and limitations
Applies to the current Docker dev setup. A Node service in `docker-compose.yml` (Vite dev server on port 5175, see `docs/developer-setup.md`) would replace this and is a separate decision. CI and production builds need their own Node step.

## References
- `vite.config.js`
- `resources/views/components/layouts/app.blade.php`
- `tests/TestCase.php`
- see ADR-2
