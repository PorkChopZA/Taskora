# Release note draft: Follow cards and get emails about them

- Created: 2026-11-30 10:56 Africa/Johannesburg
- Version/build: unversioned
- Release type: Minor
- Related PR/issue:
- Commit: 77ea62f (branch feature/card-followers)

## User-visible change
Cards have followers (ADR-26). Whoever adds a card follows it, and the creators of existing cards now follow them. The card drawer has a Follow / Following button in its header, and a Followers box on the right that lists followers; anyone who can edit the card can add another member there or remove one. The right column of the drawer now runs Priority, Assigned to, Followers, then Labels and Move to.

Followers are emailed when the card moves to another swimlane and when someone comments (with the comment). Other changes (title, description, due date, labels, checklist, priority, assignees, archive and restore) are collected for 15 minutes from the first change and sent as one email, with times in the follower's time zone. Nobody is emailed about their own actions.

## Security/compatibility impact
- Permissions: new routes `POST /{client}/boards/{board}/cards/{card}/followers` and `DELETE .../followers/{follower}`. Following yourself needs `BoardPolicy::view` (so it works on archived boards); changing other people's follows needs `updateContents`. Only members of the client can follow. Both routes are in the client isolation test.
- Migrations: `2026_11_30_102500_create_card_followers_table` adds `card_followers` and `cards.follower_digest_since`, and makes each existing card's creator a follower if still a member. Run `php artisan migrate --force` on deploy.
- Configuration (build or deploy steps): digests are delayed jobs on the existing database queue, so the `queue` worker must be running and restarted on deploy (the production `up -d` does this). No scheduler is needed. The front-end was not rebuilt; the drawer uses existing classes.
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed to feature/card-followers as 77ea62f and fast-forward merged to main on 2026-11-30 (main at df82133); not deployed. Full suite (`php artisan test`) passed, 574 tests, in the dev container before the commit. New tests: `tests/Feature/Client/CardFollowerControllerTest.php`, `tests/Feature/CardFollowerNotificationsTest.php`, `tests/Feature/CardFollowerMailTest.php`, `tests/Feature/CardFollowersMigrationTest.php`. The migration ran on the development MySQL database. Not checked by hand in a browser, and no email was checked in Mailpit. Design approved by Charl in ADR-26.

## Customer release note (draft)
**Follow cards to stay up to date**

Follow any card to get an email when it moves to a new stage or someone comments on it. Other changes are gathered up and sent together, so a burst of edits means one email rather than many. You follow the cards you create automatically, and you can add a colleague as a follower from the card.
