<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Rich text that is cleaned every time it is set (ADR-15). Only the formatting the description editor offers
 * survives: paragraphs, line breaks, bold, italic, strikethrough, headings 2 and 3, lists, quotes, code and
 * http, https and mailto links. Plain text (no tags) becomes paragraphs. Empty content becomes null.
 *
 * The stored value is safe to output unescaped, and this is the only rich text Blade outputs that way.
 *
 * @implements CastsAttributes<string|null, string|null>
 */
class SanitizedHtml implements CastsAttributes
{
    public const MAX_LENGTH = 20000;

    private static ?HtmlSanitizer $sanitizer = null;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return self::clean($value === null ? null : (string) $value);
    }

    public static function clean(?string $html): ?string
    {
        if ($html === null || trim($html) === '') {
            return null;
        }

        if (! str_contains($html, '<')) {
            $html = self::fromPlainText($html);
        }

        $clean = trim(self::sanitizer()->sanitize($html));

        return trim(html_entity_decode(strip_tags($clean), ENT_QUOTES | ENT_HTML5), " \t\n\r\0\x0B\u{A0}") === '' ? null : $clean;
    }

    /**
     * Plain text to paragraphs: blank lines separate paragraphs, single line breaks become <br>.
     */
    public static function fromPlainText(string $text): string
    {
        $paragraphs = preg_split('/\R{2,}/', trim(str_replace("\r\n", "\n", $text)));

        return collect($paragraphs)
            ->map(fn (string $paragraph): string => '<p>'.preg_replace('/\R/', '<br>', e($paragraph)).'</p>')
            ->implode('');
    }

    private static function sanitizer(): HtmlSanitizer
    {
        if (self::$sanitizer === null) {
            $config = (new HtmlSanitizerConfig)
                ->allowElement('p')
                ->allowElement('br')
                ->allowElement('strong')
                ->allowElement('b')
                ->allowElement('em')
                ->allowElement('i')
                ->allowElement('s')
                ->allowElement('h2')
                ->allowElement('h3')
                ->allowElement('ul')
                ->allowElement('ol')
                ->allowElement('li')
                ->allowElement('blockquote')
                ->allowElement('code')
                ->allowElement('pre')
                ->allowElement('a', ['href'])
                ->allowLinkSchemes(['http', 'https', 'mailto'])
                ->allowRelativeLinks(false)
                ->forceAttribute('a', 'rel', 'noopener noreferrer nofollow')
                ->forceAttribute('a', 'target', '_blank')
                ->withMaxInputLength(self::MAX_LENGTH * 2);

            // Wrappers that pasted content often brings: drop the tag, keep the text inside.
            foreach (['span', 'div', 'u', 'font', 'h1', 'h4', 'h5', 'h6', 'section', 'article', 'small', 'sup', 'sub', 'mark'] as $wrapper) {
                $config = $config->blockElement($wrapper);
            }

            self::$sanitizer = new HtmlSanitizer($config);
        }

        return self::$sanitizer;
    }
}
