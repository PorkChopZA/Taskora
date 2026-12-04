"""Real-browser check of board drag and drop (ADR-8, ADR-14) and of opening cards in a drawer without
leaving the page.

Runs against throwaway data from `php artisan i2wt:browser-fixture create`, passed in through the
BOARD_URL, EMAIL, PASSWORD and TWO_FACTOR_SECRET environment variables. Use tests/Browser/run.sh rather than running this
file directly. Exits non-zero on the first failed check.
"""

import base64
import hashlib
import hmac
import os
import struct
import sys
import time
from urllib.parse import urlsplit

from playwright.sync_api import sync_playwright

BOARD_URL = os.environ["BOARD_URL"]
EMAIL = os.environ["EMAIL"]
PASSWORD = os.environ["PASSWORD"]
TWO_FACTOR_SECRET = os.environ["TWO_FACTOR_SECRET"]
BASE_URL = "{0.scheme}://{0.netloc}".format(urlsplit(BOARD_URL))
OUT_DIR = os.environ.get("OUT_DIR", "/out")


def authentication_code(secret):
    """The current 6-digit code an authenticator app would show for the secret (RFC 6238, ADR-37)."""
    key = base64.b32decode(secret)
    digest = hmac.new(key, struct.pack(">Q", int(time.time()) // 30), hashlib.sha1).digest()
    offset = digest[-1] & 0x0F
    return str((struct.unpack(">I", digest[offset:offset + 4])[0] & 0x7FFFFFFF) % 1_000_000).zfill(6)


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

    page.goto(BASE_URL + "/login")
    page.fill("#email", EMAIL)
    page.fill("#password", PASSWORD)
    page.click("button[type=submit]")
    page.wait_for_selector("#code")
    page.fill("#code", authentication_code(TWO_FACTOR_SECRET))
    page.click("[data-two-factor-code] button[type=submit]")
    page.wait_for_url(lambda url: "two-factor" not in url)
    page.goto(BOARD_URL)
    check(lanes(page) == ["To do", "Doing", "Done"], "the board starts with To do, Doing and Done")
    check(titles(page, "To do") == ["First card", "Second card", "Third card"], "To do starts with three cards")

    # 0. The copy that follows the pointer has no list marker (it is moved to <body>, outside its list).
    card_box = column(page, "To do").locator("[data-card]").first.bounding_box()
    start = (card_box["x"] + card_box["width"] / 2, card_box["y"] + card_box["height"] / 2)
    page.mouse.move(*start)
    page.mouse.down()
    page.mouse.move(start[0] + 120, start[1] + 40, steps=10)
    page.wait_for_timeout(200)
    copy = page.locator("body > .board-drag-fallback")
    check(copy.count() == 1, "dragging shows a copy of the card")
    check(copy.evaluate("el => getComputedStyle(el).listStyleType") == "none", "the dragged copy has no list marker")
    page.screenshot(path=f"{OUT_DIR}/dragging-card.png", clip={"x": 0, "y": 0, "width": 1440, "height": 400})
    page.mouse.move(*start, steps=10)
    page.mouse.up()
    page.wait_for_timeout(200)
    check(titles(page, "To do") == ["First card", "Second card", "Third card"], "dropping a card where it was changes nothing")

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

    # 4. A plain click opens the card's drawer over the board without leaving the page; Escape closes it.
    page.reload()
    board_path = urlsplit(page.url).path
    page.locator("[data-card] a").first.click()
    page.locator("[data-card-panel-root] [data-card-panel]").wait_for()
    check(urlsplit(page.url).path == board_path and "card=" in urlsplit(page.url).query,
          "a click opens the drawer on the board page, adding only ?card= to the address")
    page.keyboard.press("Escape")
    page.wait_for_timeout(200)
    check(page.locator("[data-card-panel]").count() == 0 and "card=" not in page.url, "Escape closes the drawer")
    page.locator("[data-card] a").first.click()
    page.locator("[data-card-panel-root] [data-card-panel]").wait_for()
    page.go_back()
    page.wait_for_timeout(300)
    check(page.locator("[data-card-panel]").count() == 0 and urlsplit(page.url).path == board_path and "card=" not in page.url,
          "Back closes a drawer opened by a click and stays on the board")

    # 4a. A click where the mouse wobbles a few pixels still opens the card instead of starting a drag.
    link_box = page.locator("[data-card] a").first.bounding_box()
    middle = (link_box["x"] + link_box["width"] / 2, link_box["y"] + link_box["height"] / 2)
    page.mouse.move(*middle)
    page.mouse.down()
    page.mouse.move(middle[0] + 4, middle[1] + 3, steps=4)
    page.mouse.up()
    page.locator("[data-card-panel-root] [data-card-panel]").wait_for(timeout=3000)
    check(page.locator("body > .board-drag-fallback").count() == 0, "a click with a slight wobble opens the card, not a drag")
    page.keyboard.press("Escape")
    page.wait_for_timeout(200)

    # 4b. Clicking a swimlane's node on the drawer's progress line moves the card there, and the drawer stays.
    card_link = column(page, "To do").locator("[data-card] a").first
    moved = card_link.locator("[data-card-title]").inner_text().strip()
    card_link.click()
    page.locator("[data-card-progress]").wait_for()
    page.screenshot(path=f"{OUT_DIR}/progress-line.png", clip={"x": 0, "y": 0, "width": 1440, "height": 220})
    page.evaluate("() => { window.beforeNodeMove = true; }")
    page.locator("[data-card-progress] button[title='Move to Doing']").click()
    page.wait_for_function("() => document.querySelector('[data-card-panel-status]')?.textContent.startsWith('Moved ')")
    current = page.locator("[data-card-progress] [aria-current='step']").locator("xpath=ancestor::li[1]").inner_text().strip()
    check(current == "Doing" and moved in titles(page, "Doing") and urlsplit(page.url).path == board_path,
          "clicking a node on the progress line moves the card there and keeps the drawer open on the board")
    check(page.evaluate("() => window.beforeNodeMove === true")
          and column(page, "Doing").locator("[data-card-count]").inner_text().strip() == str(len(titles(page, "Doing")))
          and page.locator("[data-card-panel] [data-panel-section='location']").inner_text().startswith("In Doing")
          and page.locator("#move-swimlane").evaluate("el => el.selectedOptions[0].textContent.trim()") == "Doing",
          "the move saves in the background and updates the board's counts, the drawer's heading and Move to")
    page.keyboard.press("Escape")
    page.wait_for_timeout(200)

    # 5. On another page (the Overview), a card opens over that page, and saving returns to it.
    overview = BOARD_URL.split("/boards/")[0]
    page.goto(overview)
    page.locator("a[data-card-id]:visible").first.click()
    page.locator("[data-card-panel-root] [data-card-panel]").wait_for()
    check(urlsplit(page.url).path == urlsplit(overview).path, "a card on the Overview opens there")
    check(page.locator("[data-card-panel] [data-title-display]").is_visible()
          and not page.locator("[data-card-panel] #title").is_visible(),
          "the drawer shows the title as text, not a text box")
    page.click("[data-card-panel] [data-title-display]")
    check(page.locator("[data-card-panel] #title").is_visible()
          and page.evaluate("document.activeElement.id") == "title",
          "clicking the title shows its text box, focused")
    page.fill("[data-card-panel] #title", "Renamed in the drawer")
    page.click("[data-card-panel] button:has-text('Save card')")
    page.wait_for_load_state("networkidle")
    page.locator("[data-card-panel-root] [data-card-panel]").wait_for()
    check(urlsplit(page.url).path == urlsplit(overview).path and "card=" in page.url
          and "Renamed in the drawer" in page.locator("[data-card-panel] [data-title-display]").inner_text(),
          "saving in the drawer returns to the Overview with the drawer open again")
    page.screenshot(path=f"{OUT_DIR}/drawer-on-overview.png")
    page.keyboard.press("Escape")
    page.wait_for_timeout(200)
    check(page.locator("[data-card-panel]").count() == 0 and urlsplit(page.url).path == urlsplit(overview).path,
          "Escape closes the drawer and the Overview stays")

    # Collapsing a swimlane: double-click its header; it stays collapsed after a reload; double-click to expand.
    page.goto(BOARD_URL)
    lane = column(page, "Doing")
    lane.locator("[data-swimlane-name]").dblclick()
    check(lane.get_attribute("data-collapsed") is not None and lane.bounding_box()["width"] < 60
          and not lane.locator("[data-cards]").is_visible(), "double-clicking a swimlane's header collapses it")
    page.screenshot(path=f"{OUT_DIR}/collapsed-swimlane.png", clip={"x": 0, "y": 0, "width": 1440, "height": 400})
    page.reload()
    lane = column(page, "Doing")
    check(lane.get_attribute("data-collapsed") is not None
          and lane.locator("[data-swimlane-toggle]").get_attribute("aria-expanded") == "false",
          "a collapsed swimlane stays collapsed after a reload")
    lane.dblclick(position={"x": 20, "y": lane.bounding_box()["height"] - 10})
    check(lane.get_attribute("data-collapsed") is None and lane.locator("[data-cards]").is_visible(),
          "double-clicking a collapsed swimlane expands it")
    lane.locator("[data-swimlane-toggle]").focus()
    page.keyboard.press("Enter")
    check(lane.get_attribute("data-collapsed") is not None, "the toggle button collapses it from the keyboard")
    page.keyboard.press("Enter")
    check(lane.get_attribute("data-collapsed") is None, "and expands it again")

    # Archived cards: archive one from its drawer, then find it in the Archived cards drawer and search for it.
    page.goto(BOARD_URL)
    card_link = page.locator("[data-board] a[data-card-id]").first
    archived_title = card_link.locator("[data-card-title]").inner_text().strip()
    card_link.click()
    page.locator("[data-card-panel] button:has-text('Archive card')").click()
    page.wait_for_load_state("networkidle")
    check(archived_title not in [t.strip() for t in page.locator("[data-board] [data-card-title]").all_inner_texts()],
          "an archived card leaves the board")
    drawer = page.locator("[data-archived-cards] aside")
    check(drawer.is_hidden(), "the archived cards drawer starts closed")
    page.click("[data-archived-cards-open]")
    search = drawer.locator("[data-archived-cards-search]")
    check(drawer.is_visible() and search.evaluate("el => el === document.activeElement"),
          "the Archived cards button opens the drawer with the search box focused")
    search.fill(archived_title[:4].upper())
    check(drawer.locator("li[data-archived-card-title]:visible").count() == 1, "searching keeps the matching card")
    page.screenshot(path=f"{OUT_DIR}/archived-cards-drawer.png")
    search.fill("no card is called this")
    check(drawer.locator("li[data-archived-card-title]:visible").count() == 0
          and drawer.locator("[data-archived-cards-empty]").is_visible(), "a search with no match says so")
    page.keyboard.press("Escape")
    check(drawer.is_hidden(), "Escape closes the archived cards drawer")
    page.click("[data-archived-cards-open]")
    check(drawer.locator("li[data-archived-card-title]:visible").count() == 1
          and drawer.locator("li[data-archived-card-title]").count() == 1,
          "reopening the drawer lists every archived card matching what is in the search box")
    drawer.locator("a[data-card-id]").first.click()
    page.locator("[data-card-panel-root] [data-card-panel]").wait_for()
    check(drawer.is_hidden() and page.locator("[data-card-panel]").get_by_text("This card is archived.").is_visible(),
          "clicking an archived card opens it in the card drawer")

    # Calendar: a card assigned to me with a due date shows on that day, and opens in the card drawer.
    page.goto(BOARD_URL)
    card_link = page.locator("[data-board] a[data-card-id]").first
    calendar_title = card_link.locator("[data-card-title]").inner_text().strip()
    card_link.click()
    panel = page.locator("[data-card-panel-root] [data-card-panel]")
    panel.wait_for()
    panel.locator("button:has-text('Assign')").click()
    page.wait_for_load_state("networkidle")
    panel.wait_for()
    due = page.evaluate("() => new Date().toISOString().slice(0, 10)")
    panel.locator("#due_on").fill(due)
    panel.locator("button:has-text('Save card')").click()
    page.wait_for_load_state("networkidle")
    page.goto(BOARD_URL.split("/boards/")[0] + "/calendar")
    day = page.locator(f'[data-calendar-day="{due}"]')
    check(day.locator("a[data-card-id]").filter(has_text=calendar_title).count() == 1,
          "the calendar shows my card on its due date")
    with page.expect_navigation():
        page.select_option("#calendar-board", label="Browser check board")
    check("board=" in page.url and page.locator("[data-auto-submit-button]").is_hidden(),
          "choosing a board filters the calendar straight away")
    check(page.locator(f'[data-calendar-day="{due}"] a[data-card-id]').count() == 1, "the filtered calendar still shows the card")
    page.screenshot(path=f"{OUT_DIR}/calendar.png")
    page.locator(f'[data-calendar-day="{due}"] a[data-card-id]').first.click()
    page.locator("[data-card-panel-root] [data-card-panel]").wait_for()
    check("/calendar" in page.url and "card=" in page.url, "a card on the calendar opens in the card drawer there")

    # Labels and checklist save in the background: no page load, and the card on the board updates.
    client_url = BOARD_URL.split("/boards/")[0]
    for name, items in [("Release", "Tag the release\nDeploy\nAnnounce"), ("Onboarding", "Create accounts")]:
        page.goto(client_url + "/checklist-templates")
        page.fill("#name", name)
        page.fill("#items", items)
        page.click("button:has-text('Create template')")
        page.wait_for_load_state("networkidle")
    check(page.get_by_text("Created the template Onboarding.").is_visible() and page.get_by_text("3 items").is_visible(),
          "an administrator creates checklist templates")
    page.goto(BOARD_URL.rstrip("/") + "/edit#labels")
    page.fill("#new-label-name", "Urgent")
    page.click("button:has-text('Add label')")
    page.wait_for_load_state("networkidle")
    page.goto(BOARD_URL)
    page.evaluate("() => { window.stillSamePage = true; }")
    card_link = page.locator("[data-board] a[data-card-id]").first
    card_id = card_link.get_attribute("data-card-id")
    card_link.click()
    panel = page.locator("[data-card-panel-root] [data-card-panel]")
    panel.wait_for()
    check(panel.locator("button:has-text('Save labels')").count() == 0 or not panel.locator("button:has-text('Save labels')").is_visible(),
          "the labels have no Save button")
    with page.expect_response(lambda r: r.url.endswith("/labels") and r.request.method == "POST") as saved:
        panel.get_by_label("Urgent").check()
    check(saved.value.status == 200, "ticking a label saves it straight away")
    page.wait_for_function("() => document.querySelector('[data-card-panel-status]')?.textContent === 'Saved the labels.'")
    face = page.locator(f'[data-board] li[data-card]:has(a[data-card-id="{card_id}"])')
    check(face.get_by_text("Urgent").count() == 1, "the card on the board shows the new label")
    check(panel.get_by_label("Urgent").is_checked() and panel.get_by_label("Urgent").evaluate("el => el === document.activeElement"),
          "the label stays ticked and keeps the focus")

    number = panel.locator("[data-copy-card-number]").get_attribute("data-copy-card-number")
    check(len(number) == 8 and number.isdigit() and f"card={number}" in page.url,
          "the drawer shows an 8-digit Card ID, and the address uses it")
    panel.locator("[data-copy-card-number]").click()
    toast = page.locator("[data-toasts] p").last
    toast.wait_for()
    check(toast.inner_text() == f"Card ID {number} copied", "clicking the Card ID copies it and shows a toast")
    page.screenshot(path=f"{OUT_DIR}/card-id-toast.png")
    toast.wait_for(state="detached", timeout=5000)
    check(page.locator("[data-toasts] p").count() == 0, "the toast disappears after a few seconds")
    check(panel.locator("[data-card-panel-header] button:has-text('Archive card')").is_visible(), "board administrators get Archive card in the drawer's header")
    check(panel.get_by_role("tab").evaluate_all("tabs => tabs.map(tab => tab.firstChild.textContent.trim())") == ["Edit", "Comments", "Checklist", "Files", "Logs"]
          and panel.locator("[data-title-display]").is_visible() and panel.locator("#new-checklist-item").is_hidden(),
          "the card drawer has Edit, Comments, Checklist, Files and Logs tabs, starting on Edit")
    panel.get_by_role("tab", name="Checklist").click()
    check(panel.locator("#new-checklist-item").is_visible() and panel.locator("#title").is_hidden(),
          "the Checklist tab shows the checklist")
    check(panel.locator("#card-priority").input_value() == "medium" and face.get_by_text("Priority:").count() == 0,
          "a card starts at Medium priority, which the board doesn't mark")
    with page.expect_response(lambda r: r.url.endswith("/priority")) as saved:
        panel.locator("#card-priority").select_option("critical")
    page.wait_for_function("() => document.querySelector('[data-card-panel-status]')?.textContent === 'Priority set to Critical.'")
    check(saved.value.status == 200 and face.locator("[data-priority='critical'][title='Critical priority']").count() == 1
          and "Critical" in panel.locator("[data-panel-section='priority']").inner_text(),
          "changing the priority saves it straight away and the board shows a Critical chip")
    page.screenshot(path=f"{OUT_DIR}/priority.png")
    panel.locator("#new-checklist-item").fill("Check spelling")
    with page.expect_response(lambda r: r.url.endswith("/checklist") and r.request.method == "POST"):
        page.keyboard.press("Enter")
    page.wait_for_function("() => document.querySelector('[data-card-panel-status]')?.textContent === 'Added to the checklist.'")
    check(panel.locator("[data-panel-section='checklist'] li").filter(has_text="Check spelling").count() == 1
          and panel.locator("#new-checklist-item").input_value() == ""
          and panel.locator("#new-checklist-item").evaluate("el => el === document.activeElement"),
          "adding a checklist item shows it and keeps the cursor in an empty box")
    check("0/1" in face.inner_text(), "the card on the board shows the checklist count")
    panel.get_by_role("checkbox", name="Tick Check spelling").click()
    page.wait_for_function("() => document.querySelector('[data-card-panel-status]')?.textContent === 'Ticked.'")
    check(panel.get_by_role("checkbox", name="Untick Check spelling").get_attribute("aria-checked") == "true"
          and "1/1" in face.inner_text(), "ticking an item saves it and updates the board")
    check(panel.locator("[data-tab-count='checklist'] [aria-hidden]").inner_text() == "1/1"
          and int(panel.locator("[data-tab-count='logs'] [aria-hidden]").inner_text()) >= 3,
          "the Checklist and Logs tabs show their fresh counts")
    page.screenshot(path=f"{OUT_DIR}/tab-counts.png", clip={"x": 540, "y": 160, "width": 640, "height": 80})
    panel.get_by_role("button", name="Remove Check spelling").click()
    page.wait_for_function("() => document.querySelector('[data-card-panel-status]')?.textContent === 'Removed from the checklist.'")
    check(panel.locator("[data-panel-section='checklist'] li").count() == 0, "removing an item takes it off the list")
    search = panel.locator("[data-template-search]")
    search.fill("rel")
    picker = panel.locator("#checklist-template")
    check(search.is_visible() and picker.locator("option:not([hidden])").count() == 1
          and picker.input_value() == picker.locator("option", has_text="Release").get_attribute("value"),
          "searching templates narrows the dropdown and picks the match")
    page.screenshot(path=f"{OUT_DIR}/checklist-template-picker.png")
    panel.locator("[data-template-picker] button:has-text('Add')").click()
    page.wait_for_function("() => document.querySelector('[data-card-panel-status]')?.textContent === 'Added Release (3 items) to the checklist.'")
    check([t.strip() for t in panel.locator("[data-panel-section='checklist'] li span.grow").all_inner_texts()] == ["Tag the release", "Deploy", "Announce"]
          and "0/3" in face.inner_text(), "adding a template copies its items and updates the board")
    check(page.evaluate("() => window.stillSamePage === true") and "card=" in page.url,
          "none of these reloaded the page")
    check(panel.get_by_role("tab", name="Checklist").get_attribute("aria-selected") == "true",
          "the Checklist tab stays open after background saves")
    panel.get_by_role("tab", name="Logs").click()
    logs = panel.locator("#logs").inner_text()
    check("added the label Urgent" in logs and "removed" in logs, "the Logs tab lists the label and checklist changes")
    panel.get_by_role("tab", name="Comments").click()
    panel.locator("#comments textarea[name=body]").fill("Looks good")
    panel.locator("#comments button:has-text('Comment')").click()
    page.wait_for_load_state("networkidle")
    page.locator("[data-card-panel]").first.wait_for()
    comments_tab = page.locator("[data-card-panel] [role=tab]", has_text="Comments")
    check(comments_tab.get_attribute("aria-selected") == "true" and page.locator("#comments p").filter(has_text="Looks good").first.is_visible(),
          "after commenting, the drawer opens again on the Comments tab")
    page.screenshot(path=f"{OUT_DIR}/background-saves.png")

    # The Edit tab marks a card with a due date (set in the calendar check above).
    page.goto(BOARD_URL)
    page.locator("[data-board] a[data-card-id]").filter(has=page.locator("[data-card-title]", has_text=calendar_title)).first.click()
    edit_tab = page.locator("[data-card-panel-root] #card-tabs-tab-0")
    edit_tab.wait_for()
    check(edit_tab.locator("[data-tab-icon='due-date']").is_visible(), "the Edit tab shows a calendar icon for a card with a due date")
    page.screenshot(path=f"{OUT_DIR}/edit-tab-icons.png", clip={"x": 540, "y": 160, "width": 640, "height": 80})

    page.goto(BOARD_URL)
    page.locator("[data-board] li[data-card]:has([data-priority='critical'])").first.screenshot(path=f"{OUT_DIR}/priority-dot.png")

    check(errors == [], "no JavaScript errors" + (": " + "; ".join(errors) if errors else ""))
    browser.close()
