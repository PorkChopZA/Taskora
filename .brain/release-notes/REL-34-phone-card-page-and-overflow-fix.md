# Release note draft: Cards open as a page on phones, and the board no longer stretches sideways

- Created: 2026-11-30 12:06 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor
- Related PR/issue:
- Commit: ecef11d (branch feature/phone-card-page)

## User-visible change
On a phone (a screen under 640px wide, or a phone turned on its side), tapping a card opens the card's own page instead of the drawer. Its close button, and Escape, go back to the page it was opened from (the board, My tasks, the Overview or the Calendar). Saving a change or adding a comment stays on the card, and archiving it goes back to where it was opened from. Desktops and tablets keep the drawer.

On phones the card's header now wraps: the title has its own line (up to three lines), with the Card ID and the Follow, Archive and Close buttons below it.

Fixed: on phones the board page was laid out about 880px wide, so the phone zoomed it out, and an open card stretched across that width. This was most visible with a long title. The page now fits the screen.

## Security/compatibility impact
- Permissions: none. The card page's new `?from=` is accepted only as a path inside the current client, checked the same way as `return_to`; anything else is ignored and close goes to the board.
- Migrations: none.
- Configuration (build or deploy steps): the front-end must be rebuilt (`resources/js/app.js` and Tailwind classes changed); the production image build does this.
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed to feature/phone-card-page as ecef11d and fast-forward merged to main on 2026-11-30 (main at 778e48b); pushed, not deployed. Full suite (`php artisan test`) passed, 576 tests, before the commit. New test: `test_the_card_page_closes_to_the_page_it_was_opened_from_inside_the_client` in `tests/Feature/Client/CardControllerTest.php`. Checked in Chromium (Playwright) on throwaway fixture data with a long card title, from the board page: at 390x844 (mobile) a tap opened the card page with `?from=`, the page was 390px wide, a comment saved and stayed on the card page, and close returned to the board; at 844x390 (mobile) a tap opened the card page; at 1440x900 a click opened the drawer in place; no JavaScript errors. My tasks, the Overview and the Calendar were not checked in the browser. Cause of the overflow: KN-17.

## Customer release note (draft)
**Cards are easier to use on your phone**

On a phone, tapping a card now opens it full screen, and the close button takes you back to where you were. Boards also fit your phone's screen properly again, even when a card has a long title.
