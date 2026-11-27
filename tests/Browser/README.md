# Browser check

Feature tests can't drag, so board drag and drop is checked in a real browser before each release that touches the board or its scripts (ADR-8, ADR-14). The check is not part of `php artisan test`.

## Run it

With the Taskora containers running and the front-end built (`npm run build`):

```bash
tests/Browser/run.sh
```

It:

1. creates a throwaway client, member and board with `php artisan taskora:browser-fixture create` (local and testing environments only);
2. runs `drag_and_drop.py` in Chromium through the `mcr.microsoft.com/playwright/python:v1.49.0-noble` image, against http://localhost:8083;
3. deletes the throwaway data again, even if a check fails.

Each check prints `PASS` or `FAIL`, and the script stops at the first failure with a non-zero exit code. Screenshots of the refused-move cases go to a temporary folder (set `OUT_DIR` to choose one).

## What it checks

- A card dragged to another swimlane is saved, its count updates, and it stays there after a reload.
- A swimlane dragged by its name is saved and stays there after a reload.
- When the server refuses a move (422) or the session has expired (419), the card goes back and the message shows.
- A plain click still opens the card panel.
- No JavaScript errors.

Record the result in the release note. See KN-8 for why the image needs a `pip install`.
