# Knowledge: Text inside a mail panel is parsed as Markdown twice, so escaped links come back

- Date/time: 2026-11-30 10:47 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Validation status: Tested

## Context
Laravel 13.44 Markdown mail (`Illuminate\Mail\Markdown`), building the comment email for card followers (ADR-26). People's text goes into the email, so `[text](url)` and `![](url)` must not become links or images.

## Finding
Blade's `{{ }}` escapes HTML but not Markdown, and Laravel's secured Markdown encoding is off unless `Markdown::withSecuredEncoding()` is called. Escaping `[` and `]` with backslashes stops a link in normal body text. Inside `<x-mail::panel>` it doesn't: the panel component runs `Markdown::parse()` on its slot, which removes the backslashes, and the whole message is then parsed again, so `\[this\](https://example.com)` came out as `<a href="https://example.com">`. `tests/Feature/CardFollowerMailTest.php` failed with the panel and passed once the comment was written as a `>` blockquote, line by line, outside any component.

## Resolution or guidance
- Escape people's text with `App\Mail\Concerns\EscapesMarkdownLinks` and put it in plain Markdown (paragraphs, list items, `>` quotes), not inside `x-mail::panel` or other components that parse their slot.
- The older `CardAssignedMail` and `InvitationMail` don't escape card titles or names; that is unchanged.

## Applicability and limitations
Markdown mailables with user-written text. Not tested with `withSecuredEncoding()` switched on, which would change how all `{{ }}` output is escaped.

## References
`vendor/laravel/framework/src/Illuminate/Mail/Markdown.php`, `app/Mail/Concerns/EscapesMarkdownLinks.php`, `resources/views/mail/card-commented.blade.php`, `tests/Feature/CardFollowerMailTest.php`, ADR-26.
