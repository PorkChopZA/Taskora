# Knowledge: The PHP container has no GD, so UploadedFile::fake()->image() fails in tests

- Date/time: 2026-12-03 14:49 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Validation status: Tested

## Context
Writing feature tests for card attachments (ADR-36) that upload screenshots.

## Finding
`UploadedFile::fake()->image('shot.png')` throws `LogicException: GD extension is not installed.` The dev image (`docker/php/Dockerfile`) and the production image install only `pdo_mysql`, `bcmath`, `intl`, `zip` and `pcntl`.

## Resolution or guidance
Build a real image from bytes instead: `UploadedFile::fake()->createWithContent('shot.png', base64_decode('<a 1x1 PNG>'))`, as `tests/Feature/Client/CardAttachmentControllerTest.php` does with its `png()` helper. Don't add GD just for tests; that changes both images.

## Applicability and limitations
Applies while the images don't install GD. If image processing (thumbnails) is ever added, GD or Imagick has to be installed anyway, and `fake()->image()` will work again.

## References
- `tests/Feature/Client/CardAttachmentControllerTest.php`
- ADR-36
