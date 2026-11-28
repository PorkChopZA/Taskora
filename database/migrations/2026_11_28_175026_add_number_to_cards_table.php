<?php

use App\Models\Card;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Each card gets a random, unique 8-digit Card ID, used in its address (ADR-18).
     */
    public function up(): void
    {
        Schema::table('cards', function (Blueprint $table) {
            $table->unsignedInteger('number')->nullable()->after('id');
        });

        $taken = [];

        DB::table('cards')->orderBy('id')->select('id')->lazyById()->each(function (object $card) use (&$taken): void {
            do {
                $number = random_int(Card::NUMBER_MIN, Card::NUMBER_MAX);
            } while (isset($taken[$number]));

            $taken[$number] = true;
            DB::table('cards')->where('id', $card->id)->update(['number' => $number]);
        });

        Schema::table('cards', function (Blueprint $table) {
            $table->unsignedInteger('number')->nullable(false)->change();
            $table->unique('number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cards', function (Blueprint $table) {
            $table->dropUnique(['number']);
            $table->dropColumn('number');
        });
    }
};
