#!/usr/bin/env bash
# Real-browser check of board drag and drop (ADR-8, ADR-14). Run from anywhere:
#   tests/Browser/run.sh
# Needs the i2wT containers running and the front-end built. Creates throwaway data, runs Chromium
# through Playwright in Docker against http://localhost:8083, and always deletes the data afterwards.
set -euo pipefail

cd "$(dirname "$0")/../.."
IMAGE="mcr.microsoft.com/playwright/python:v1.49.0-noble"
OUT_DIR="${OUT_DIR:-$(mktemp -d)}"

SLUG=""
cleanup() {
    if [[ -n "$SLUG" ]]; then
        docker compose exec -T -u www-data app php artisan i2wt:browser-fixture delete --slug="$SLUG" >/dev/null
    fi
}
trap cleanup EXIT

while IFS='=' read -r key value; do
    case "$key" in
        SLUG) SLUG="$value" ;;
        EMAIL) EMAIL="$value" ;;
        PASSWORD) PASSWORD="$value" ;;
        TWO_FACTOR_SECRET) TWO_FACTOR_SECRET="$value" ;;
        BOARD_URL) BOARD_URL="$value" ;;
    esac
done < <(docker compose exec -T -u www-data app php artisan i2wt:browser-fixture create)

echo "Fixture: $SLUG. Screenshots: $OUT_DIR"

docker run --rm --network host --user "$(id -u):$(id -g)" \
    -e HOME=/tmp -e PLAYWRIGHT_BROWSERS_PATH=/ms-playwright \
    -e BOARD_URL="$BOARD_URL" -e EMAIL="$EMAIL" -e PASSWORD="$PASSWORD" -e TWO_FACTOR_SECRET="$TWO_FACTOR_SECRET" \
    -v "$PWD/tests/Browser":/scripts:ro -v "$OUT_DIR":/out -w /tmp "$IMAGE" \
    sh -c 'python -m pip install -q --disable-pip-version-check --target /tmp/pw playwright==1.49.0 2>/dev/null \
        && python -I -c "import sys; sys.path.insert(0, \"/tmp/pw\"); exec(compile(open(\"/scripts/drag_and_drop.py\").read(), \"drag_and_drop.py\", \"exec\"))"'
