<?php

namespace App\Mail\Concerns;

/**
 * Markdown emails turn text into Markdown after Blade escapes its HTML, so text people typed (a comment, a
 * card title, a checklist item) could still become a link or an image. Escaping backslashes and square
 * brackets stops that and leaves the text readable in the plain-text part.
 */
trait EscapesMarkdownLinks
{
    protected function withoutMarkdownLinks(string $text): string
    {
        return str_replace(['\\', '[', ']'], ['\\\\', '\\[', '\\]'], $text);
    }
}
