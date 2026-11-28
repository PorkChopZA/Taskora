# Knowledge: symfony/html-sanitizer 8 writes <br /> and encodes = and @ in attributes

- Date/time: 2026-11-28 21:22 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Validation status: Tested

## Context
Card descriptions are cleaned by `App\Casts\SanitizedHtml` with symfony/html-sanitizer v8.1.13 (ADR-15). Four tests added with it (`tests/Feature/SanitizedHtmlTest.php`, `tests/Feature/ConvertCardDescriptionsMigrationTest.php`) had failed since the styling commit c4f0ad7.

## Finding
- The sanitiser writes void elements in XHTML style: `<br>` comes out as `<br />`.
- In attribute values it writes `=` as `&#61;` and `@` as `&#64;`: `https://example.com/a?b=1` becomes `href="https://example.com/a?b&#61;1"`. A browser (and PHP's `Dom\HTMLDocument`) reads both back as the original address, so links work.
- `nl2br()` keeps the newline after each `<br>` it adds; `preg_replace('/\R/', '<br>', …)` replaces it.
- Separately, the description migration skipped any description containing `<`, treating it as HTML. Before ADR-15 every description was plain text, so text such as `a <b> c` would have been stored, and then output, as raw HTML. The migration now converts every description.

## Resolution or guidance
Compare sanitiser output with the sanitiser's own format (`<br />`, `&#61;`, `&#64;`), or parse it and compare attributes, rather than with hand-written HTML. Don't use "contains `<`" to tell old plain text from HTML in data that was plain text before.

## Applicability and limitations
symfony/html-sanitizer 8.x as configured in `app/Casts/SanitizedHtml.php`. Other versions or settings may format differently.

## References
`app/Casts/SanitizedHtml.php`, `database/migrations/2026_11_27_195430_convert_card_descriptions_to_html.php`, `tests/Feature/SanitizedHtmlTest.php`, `tests/Feature/ConvertCardDescriptionsMigrationTest.php`, ADR-15.
