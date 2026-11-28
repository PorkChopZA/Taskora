<?php

namespace Tests\Feature;

use App\Models\Card;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The migration that gives existing cards their Card IDs (ADR-18).
 */
class CardNumbersMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_cards_get_different_8_digit_numbers(): void
    {
        $ids = Card::factory()->count(25)->create()->pluck('id');

        $migration = require database_path('migrations/2026_11_28_175026_add_number_to_cards_table.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('cards', 'number'));
        $migration->up();

        $numbers = DB::table('cards')->whereIn('id', $ids)->pluck('number');
        $this->assertCount(25, $numbers->unique());
        $numbers->each(fn ($number) => $this->assertTrue($number >= Card::NUMBER_MIN && $number <= Card::NUMBER_MAX));
    }
}
