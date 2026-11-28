# Release note draft: Old card descriptions are always escaped when they become rich text

- Created: 2026-11-28 21:23 Africa/Johannesburg
- Version/build: unversioned
- Release type: Patch (security fix to an undeployed migration, plus test fixes)
- Related PR/issue:
- Commit: 2c3c727 (branch main)

## User-visible change
No visible change for cards that are already rich text. When an environment with plain-text descriptions runs the rich-text migration, every description is now escaped, so text such as `a <b> c` shows as written instead of becoming HTML. Line breaks in converted plain text become `<br>` without a leftover newline.

## Security/compatibility impact
- Permissions: none.
- Migrations: `2026_11_27_195430_convert_card_descriptions_to_html` changed: it converts every non-empty description instead of skipping those containing `<`. Before this fix, such a description would have been left as raw HTML and output unescaped in the card drawer. The dev database already ran the old version; its three descriptions were checked and are safe. The migration has not run on any other environment, as far as this project's notes record.
- Configuration (build or deploy steps): none beyond running migrations as usual.
- Browser storage: none.
- API clients or integrations: none.

## Validation
Committed directly on `main` and pushed to GitHub at Charl's request; no pull request or review. `php artisan test` (as `www-data`): 530 passed, 0 failed. The four tests that had failed since c4f0ad7 now pass: `tests/Feature/SanitizedHtmlTest.php` (expectations updated to the sanitiser's output, see KN-14, plus a new test for text with a tag) and `tests/Feature/ConvertCardDescriptionsMigrationTest.php` (rewritten: every description is escaped, including one that looks like an attack). Not deployed.

## Customer release note (draft)
None needed: this fixes an internal data migration before release.
