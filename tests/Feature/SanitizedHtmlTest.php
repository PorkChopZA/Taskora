<?php

namespace Tests\Feature;

use App\Casts\SanitizedHtml;
use App\Models\Board;
use App\Models\Card;
use App\Models\Client;
use App\Models\Membership;
use App\Models\Swimlane;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Card descriptions are rich text cleaned on save (ADR-15): nothing outside the editor's formatting survives.
 */
class SanitizedHtmlTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The sanitiser (symfony/html-sanitizer 8) writes line breaks as <br />; browsers treat it like <br>.
     */
    public function test_the_editors_formatting_is_kept(): void
    {
        $html = '<h2>Goals</h2><h3>Detail</h3><p><strong>Bold</strong> <em>italic</em> <s>gone</s> <code>x()</code><br>next line</p>'
            .'<ul><li>One</li></ul><ol><li>First</li></ol><blockquote><p>Quoted</p></blockquote><pre><code>code block</code></pre>';

        $this->assertSame(str_replace('<br>', '<br />', $html), SanitizedHtml::clean($html));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function dangerousInput(): array
    {
        return [
            'script element' => ['<p>Hi</p><script>alert(1)</script>', '<p>Hi</p>'],
            'event handler' => ['<p onclick="alert(1)">Hi</p>', '<p>Hi</p>'],
            'javascript link' => ['<p><a href="javascript:alert(1)">x</a></p>', '<p><a rel="noopener noreferrer nofollow" target="_blank">x</a></p>'],
            'data link' => ['<p><a href="data:text/html,<script>alert(1)</script>">x</a></p>', '<p><a rel="noopener noreferrer nofollow" target="_blank">x</a></p>'],
            'image' => ['<p>Hi<img src="x" onerror="alert(1)"></p>', '<p>Hi</p>'],
            'iframe' => ['<p>Hi</p><iframe src="https://evil.example"></iframe>', '<p>Hi</p>'],
            'inline style' => ['<p style="color:red">Hi</p>', '<p>Hi</p>'],
            'style element' => ['<style>p{display:none}</style><p>Hi</p>', '<p>Hi</p>'],
            'relative link' => ['<p><a href="/admin">x</a></p>', '<p><a rel="noopener noreferrer nofollow" target="_blank">x</a></p>'],
        ];
    }

    #[DataProvider('dangerousInput')]
    public function test_anything_dangerous_is_removed(string $input, string $expected): void
    {
        $this->assertSame($expected, SanitizedHtml::clean($input));
    }

    /**
     * The sanitiser writes = and @ in addresses as character references (&#61; and &#64;); browsers read them
     * back as the same address.
     */
    public function test_links_keep_safe_addresses_and_open_safely(): void
    {
        $clean = SanitizedHtml::clean('<p><a href="https://example.com/a?b=1">site</a> <a href="mailto:a@example.com">mail</a></p>');

        $this->assertSame(
            '<p><a href="https://example.com/a?b&#61;1" rel="noopener noreferrer nofollow" target="_blank">site</a> <a href="mailto:a&#64;example.com" rel="noopener noreferrer nofollow" target="_blank">mail</a></p>',
            $clean,
        );

        $links = HTMLDocument::createFromString('<!doctype html><body>'.$clean, LIBXML_NOERROR)->querySelectorAll('a');
        $this->assertSame('https://example.com/a?b=1', $links[0]->getAttribute('href'));
        $this->assertSame('mailto:a@example.com', $links[1]->getAttribute('href'));
    }

    public function test_pasted_wrappers_go_but_their_text_stays(): void
    {
        $this->assertSame('<p>Hello world</p>', SanitizedHtml::clean('<div><p><span style="font-weight:bold">Hello</span> <u>world</u></p></div>'));
    }

    /**
     * Plain text means text without tags (ADR-15). Text with a tag in it is treated as HTML and cleaned instead.
     */
    public function test_plain_text_becomes_escaped_paragraphs(): void
    {
        $this->assertSame(
            '<p>First line<br />second line &amp; more &gt; less</p><p>New paragraph</p>',
            SanitizedHtml::clean("First line\nsecond line & more > less\n\nNew paragraph"),
        );
    }

    public function test_text_with_a_tag_is_cleaned_as_html(): void
    {
        $this->assertSame('Hi <b>there</b>', SanitizedHtml::clean('Hi <b>there</b><script>x</script>'));
    }

    public function test_empty_content_is_stored_as_null(): void
    {
        foreach ([null, '', '   ', '<p></p>', '<p><br></p>', '<p>&nbsp;</p>', '<script>x</script>'] as $empty) {
            $this->assertNull(SanitizedHtml::clean($empty), var_export($empty, true));
        }
    }

    public function test_saving_a_card_cleans_its_description(): void
    {
        $client = Client::factory()->create();
        $board = Board::factory()->for($client)->create();
        $card = Card::factory()->for(Swimlane::factory()->for($board))->create();
        $member = Membership::factory()->for($client)->onBoards($board)->create()->user;

        $this->actingAs($member)->patch(route('client.boards.cards.update', [$client, $board, $card]), [
            'title' => 'Card',
            'description' => '<p onmouseover="steal()"><strong>Ship</strong> it</p><script>steal()</script>',
        ]);

        $this->assertSame('<p><strong>Ship</strong> it</p>', $card->fresh()->description);
    }

    public function test_descriptions_over_20000_characters_are_refused(): void
    {
        $client = Client::factory()->create();
        $board = Board::factory()->for($client)->create();
        $card = Card::factory()->for(Swimlane::factory()->for($board))->create();

        $this->actingAs(Membership::factory()->for($client)->create()->user)
            ->patch(route('client.boards.cards.update', [$client, $board, $card]), ['title' => 'Card', 'description' => str_repeat('a', 20001)])
            ->assertSessionHasErrors('description');
    }

    public function test_the_drawer_has_the_editor_with_a_textarea_fallback_and_the_read_only_view_shows_the_formatting(): void
    {
        $client = Client::factory()->create();
        $board = Board::factory()->for($client)->create();
        $card = Card::factory()->for(Swimlane::factory()->for($board))->create(['description' => '<p><strong>Ship</strong> it</p>']);
        $member = Membership::factory()->for($client)->onBoards($board)->create()->user;

        $this->actingAs($member)->get(route('client.cards.panel', [$client, $card]))
            ->assertSee('data-rich-text', false)
            ->assertSee('data-rich-text-command="bold"', false)
            ->assertSee('&lt;p&gt;&lt;strong&gt;Ship&lt;/strong&gt; it&lt;/p&gt;</textarea>', false);

        $board->forceFill(['archived_at' => now()])->save();

        $this->actingAs($member)->get(route('client.cards.panel', [$client, $card]))
            ->assertSee('<p><strong>Ship</strong> it</p>', false)
            ->assertDontSee('data-rich-text-editor', false);
    }
}
