<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Card descriptions become rich text (ADR-15). Before this migration every description was plain text, so
 * every one is escaped, with blank lines becoming paragraphs and single line breaks becoming <br>. Text that
 * merely looks like HTML (for example "a <b> c") is escaped too: descriptions are output unescaped after
 * this, so leaving it alone would let old text run as HTML. The conversion is written out here, not
 * borrowed from app code, so it never changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('cards')->whereNotNull('description')->orderBy('id')->chunkById(500, function ($cards): void {
            foreach ($cards as $card) {
                $paragraphs = preg_split('/\R{2,}/', trim(str_replace("\r\n", "\n", $card->description)));
                $html = implode('', array_map(
                    fn (string $paragraph): string => '<p>'.preg_replace('/\R/', '<br>', htmlspecialchars($paragraph, ENT_QUOTES | ENT_HTML5, 'UTF-8')).'</p>',
                    $paragraphs,
                ));

                DB::table('cards')->where('id', $card->id)->update(['description' => $html]);
            }
        });
    }

    public function down(): void
    {
        DB::table('cards')->whereNotNull('description')->orderBy('id')->chunkById(500, function ($cards): void {
            foreach ($cards as $card) {
                $text = str_replace(['<br>', '<br />', '</p><p>'], ["\n", "\n", "\n\n"], $card->description);

                DB::table('cards')->where('id', $card->id)->update([
                    'description' => html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                ]);
            }
        });
    }
};
