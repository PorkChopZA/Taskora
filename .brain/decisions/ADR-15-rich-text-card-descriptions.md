# ADR: Rich-text card descriptions with Tiptap, stored as sanitised HTML

- Created: 2026-11-27 21:51 Africa/Johannesburg
- Author: Charl (recorded with Claude Code)
- Status: Accepted
- Supersedes: None

## Context
Charl asked for the card description to be a WYSIWYG editor. Today `cards.description` is plain text (up to 5,000 characters), shown escaped with line breaks kept (ADR-7, REL-12), and edited in a textarea in the card drawer. Comments stay plain text (ADR-12). The front end is Blade with small vanilla scripts; SortableJS is the only runtime npm package (ADR-8). Boost guidelines ask for approval before new dependencies. `league/commonmark` is already installed (Laravel depends on it); no HTML sanitiser is installed.

Any rich text stored as HTML and shown unescaped is a cross-site scripting risk: a member could save a script in a description that runs for everyone who opens the card. Whatever the editor, the server must decide what HTML is allowed.

## Options considered
1. **Tiptap 3 (ProseMirror-based, MIT) with a small toolbar in the theme; HTML cleaned on save with `symfony/html-sanitizer` (MIT).**
   - Advantages: a modern editor whose allowed formatting is set in code, so the editor can only produce what the sanitiser allows; the toolbar is ours, so it matches the theme; loaded only when a card drawer opens.
   - Disadvantages: two new dependencies (`@tiptap/core` with `@tiptap/starter-kit` and the link extension, and `symfony/html-sanitizer`); the toolbar is code we write and maintain.
2. **Trix 2 (Basecamp, MIT); HTML cleaned on save with `symfony/html-sanitizer`.**
   - Advantages: drop-in editor with its own toolbar and form integration; very little glue code.
   - Disadvantages: two new dependencies; its toolbar and styles look different from the theme and need overriding; it has file attachments built in, which must be switched off (attachments are a separate decision).
3. **Markdown with a formatting toolbar and a preview tab, rendered with `league/commonmark` in safe mode.**
   - Advantages: no new PHP dependency; stored text stays readable; safe rendering is built in.
   - Disadvantages: not WYSIWYG: people type `**bold**` and see formatting only in the preview.

## Decision
Proposed: option 1.

- Formatting allowed: paragraphs, line breaks, bold, italic, strikethrough, headings (levels 2 and 3), bulleted and numbered lists, block quotes, inline code, code blocks, and links (`http`, `https` and `mailto` only, opened with `rel="noopener noreferrer nofollow"`). Nothing else: no images, tables, colours, inline styles or embeds.
- The Tiptap editor is configured with exactly these, and a toolbar in the theme offers them (bold, italic, strikethrough, heading, bulleted list, numbered list, quote, code, link).
- The server sanitises every description on save with `symfony/html-sanitizer`, using the same allow-list. The sanitised HTML is what's stored and shown; it's the only place Blade outputs HTML unescaped.
- Limit: 20,000 characters of stored HTML (the plain-text limit was 5,000 characters).
- Existing plain-text descriptions are converted once by a migration: escaped, with blank lines becoming paragraphs and single line breaks becoming `<br>`.
- The editor is loaded only when a card drawer with an editable description opens (its own Vite chunk, like the board script). Without JavaScript the field falls back to a plain textarea of the stored HTML.
- Comments stay plain text (ADR-12).

## Consequences
Descriptions can be formatted while the server keeps control of what HTML exists. Two dependencies to keep up to date. A real-browser check of the editor joins the browser check (ADR-14), since feature tests can't type into it.

## Approval and evidence
Approved by Charl on 2026-11-27 (Claude Code session, answer "Tiptap").
Implemented in: not yet.
