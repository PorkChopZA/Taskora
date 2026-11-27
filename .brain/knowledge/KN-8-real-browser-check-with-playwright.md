# Knowledge: Drag and drop is checked in a real browser with the Playwright Python image, plus a pip install

- Date/time: 2026-11-27 20:08 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Validation status: Tested

## Context
ADR-8 asks for a real-browser check before each release that touches the board, because feature tests can't drag. Phase 5 (SortableJS 1.15.7) was checked this way on 2026-11-27. The image `mcr.microsoft.com/playwright/python:v1.49.0-noble` was already on this machine.

## Finding
- The image ships Chromium in `/ms-playwright` but **not** the `playwright` Python package, and `python -m venv` fails in it (no ensurepip). Installing with `python -m pip install --target /tmp/pw playwright==1.49.0` (matching the bundled browsers) works.
- Sortable runs with `forceFallback: true` (`resources/js/board.js`), so Playwright's ordinary mouse moves drag cards and swimlanes. Moving the mouse in about 25 steps with a short pause before releasing was reliable.
- Changing the page's CSRF meta tag does not simulate an expired session if the script reads the token once at load. `board.js` now reads it for every request; failures are simulated more reliably with `page.route("**/move", ...)` returning 419 or 422.

## Resolution or guidance
Run a script from a scratch folder (not the repo) against http://localhost:8083:

```bash
docker run --rm --network host --user "$(id -u):$(id -g)" -e HOME=/tmp -e PLAYWRIGHT_BROWSERS_PATH=/ms-playwright \
  -v "$SCRIPTS":/scripts:ro -v "$OUT":/out -w /tmp mcr.microsoft.com/playwright/python:v1.49.0-noble \
  sh -c 'python -m pip install -q --target /tmp/pw playwright==1.49.0 && python -I -c "import sys; sys.path.insert(0, \"/tmp/pw\"); exec(open(\"/scripts/dnd.py\").read())"'
```

The 2026-11-27 script signed in as a client member, dragged a card into another swimlane and reloaded to confirm it stayed; dragged a swimlane by its name to the start; made the move endpoint answer 422 and then 419 and confirmed the card went back and the error banner showed; clicked a card to confirm a plain click still opens it; and collected page errors (none). Running it changes the board it uses.

## Applicability and limitations
Development only. The script lived in a scratch folder and is not in the repo; adding a browser test folder to the repo is a separate decision (Boost guidelines ask for approval before new base folders, and Laravel Dusk is not installed).

Update 2026-11-27: the check is now in the repo (ADR-14): `tests/Browser/run.sh` runs `tests/Browser/drag_and_drop.py` against throwaway data from `php artisan taskora:browser-fixture`, and deletes the data afterwards. The guidance above about the image and `pip install --target` still applies.

## References
- `resources/js/board.js`, `resources/views/client/boards/show.blade.php`
- ADR-8, REL-13
