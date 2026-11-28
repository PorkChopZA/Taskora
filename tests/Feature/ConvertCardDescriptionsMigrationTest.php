<?php

namespace Tests\Feature;

use App\Models\Card;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The one-off conversion of plain-text descriptions to HTML (ADR-15).
 */
class ConvertCardDescriptionsMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_plain_text_description_is_escaped_into_paragraphs(): void
    {
        $plain = Card::factory()->create();
        $looksLikeHtml = Card::factory()->create();
        $none = Card::factory()->create(['description' => null]);
        DB::table('cards')->where('id', $plain->id)->update(['description' => "Line one\nline <two>\n\nSecond & last"]);
        DB::table('cards')->where('id', $looksLikeHtml->id)->update(['description' => '<img src=x onerror="alert(1)">']);

        $migration = require database_path('migrations/2026_11_27_195430_convert_card_descriptions_to_html.php');
        $migration->up();

        $this->assertSame('<p>Line one<br>line &lt;two&gt;</p><p>Second &amp; last</p>', DB::table('cards')->where('id', $plain->id)->value('description'));
        $this->assertSame('<p>&lt;img src=x onerror=&quot;alert(1)&quot;&gt;</p>', DB::table('cards')->where('id', $looksLikeHtml->id)->value('description'));
        $this->assertNull(DB::table('cards')->where('id', $none->id)->value('description'));
    }
}
