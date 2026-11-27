"""Real-browser check of board drag and drop (ADR-8, ADR-14).

Runs against throwaway data from `php artisan taskora:browser-fixture create`, passed in through the
BOARD_URL, EMAIL and PASSWORD environment variables. Use tests/Browser/run.sh rather than running this
file directly. Exits non-zero on the first failed check.
"""

import os
import sys
from urllib.parse import urlsplit

from playwright.sync_api import sync_playwright

BOARD_URL = os.environ["BOARD_URL"]
EMAIL = os.environ["EMAIL"]
PASSWORD = os.environ["PASSWORD"]
BASE_URL = "{0.scheme}://{0.netloc}".format(urlsplit(BOARD_URL))
OUT_DIR = os.environ.get("OUT_DIR", "/out")


def drag(page, source, target, edge="middle"):
    """Drag with real mouse moves; Sortable runs in fallback mode, so these are what it listens to."""
    s = source.bounding_box()
    t = target.bounding_box()
    page.mouse.move(s["x"] + s["width"] / 2, s["y"] + s["height"] / 2)
    page.mouse.down()
    page.mouse.move(s["x"] + s["width"] / 2 + 5, s["y"] + s["height"] / 2 + 5, steps=5)
    x = t["x"] + (8 if edge == "left" else t["width"] / 2)
    y = t["y"] + t["height"] / 2
    page.mouse.move(x, y, steps=25)
    page.wait_for_timeout(200)
    page.mouse.up()


def column(page, name):
    return page.locator("[data-swimlane]").filter(has=page.locator("[data-swimlane-name]", has_text=name)).first


def titles(page, name):
    return [t.strip() for t in column(page, name).locator("[data-card-title]").all_inner_texts()]


def lanes(page):
    return [t.strip() for t in page.locator("[data-swimlane-name]").all_inner_texts()]


def check(condition, message):
    print(("PASS " if condition else "FAIL ") + message)
    if not condition:
        sys.exit(1)


with sync_playwright() as p:
    browser = p.chromium.launch()
    page = browser.new_page(viewport={"width": 1440, "height": 900})
    errors = []
    page.on("pageerror", lambda error: errors.append(str(error)))

    page.goto(BASE_URL + "/")
    page.fill("#email", EMAIL)
    page.fill("#password", PASSWORD)
    page.click("button[type=submit]")
    page.goto(BOARD_URL)
    check(lanes(page) == ["To do", "Doing", "Done"], "the board starts with To do, Doing and Done")
    check(titles(page, "To do") == ["First card", "Second card", "Third card"], "To do starts with three cards")

    # 1. A card dragged into another swimlane is saved and stays there.
    with page.expect_response(lambda r: r.url.endswith("/move")) as response:
        drag(page, column(page, "To do").locator("[data-card]").first, column(page, "Doing").locator("[data-cards]"))
    check(response.value.status == 200, "the card move is saved")
    check(column(page, "Doing").locator("[data-card-count]").inner_text().strip() == "1", "the Doing count updates")
    page.reload()
    check(titles(page, "Doing") == ["First card"] and titles(page, "To do") == ["Second card", "Third card"],
          "the card is still in Doing after a reload")

    # 2. A swimlane dragged by its name to the start is saved and stays there.
    with page.expect_response(lambda r: r.url.endswith("/move")) as response:
        drag(page, column(page, "Done").locator("[data-swimlane-handle]"), column(page, "To do"), edge="left")
    check(response.value.status == 200, "the swimlane move is saved")
    page.reload()
    check(lanes(page) == ["Done", "To do", "Doing"], "Done is first after a reload")

    # 3. When the server refuses a move, the card goes back and the reason is shown.
    failures = [
        ("422", lambda route: route.fulfill(status=422, content_type="application/json",
                                            body='{"message":"x","errors":{"swimlane_id":["Refused for the check."]}}'),
         "Refused for the check."),
        ("419", lambda route: route.fulfill(status=419, body=""), "Your session has expired"),
    ]
    for label, handler, expected in failures:
        page.route("**/move", handler)
        before = {name: titles(page, name) for name in lanes(page)}
        with page.expect_response(lambda r: r.url.endswith("/move")):
            drag(page, column(page, "To do").locator("[data-card]").first, column(page, "Done").locator("[data-cards]"))
        page.wait_for_timeout(300)
        after = {name: titles(page, name) for name in lanes(page)}
        banner = page.locator("[data-board-error]")
        check(before == after, f"a {label} answer puts the card back")
        check(banner.is_visible() and expected in banner.inner_text(), f"a {label} answer shows its message")
        page.screenshot(path=f"{OUT_DIR}/refused-{label}.png")
        page.unroute("**/move")

    # 4. A plain click still opens the card.
    page.reload()
    page.locator("[data-card] a").first.click()
    check("/cards/" in page.url and page.locator("[data-card-panel]").is_visible(), "a click opens the card panel")

    check(errors == [], "no JavaScript errors" + (": " + "; ".join(errors) if errors else ""))
    browser.close()
