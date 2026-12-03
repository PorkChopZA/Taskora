<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. When each card entered its current swimlane (ADR-32): the completed date in the Completed
     * cards report, and the swimlane date in the Open cards report.
     */
    public function up(): void
    {
        Schema::table('cards', function (Blueprint $table) {
            $table->timestamp('swimlane_entered_at')->nullable()->after('swimlane_id');
        });

        $this->backfill();
    }

    /**
     * Existing cards: the time of their latest move to another swimlane (every move is logged since ADR-12, so the
     * latest one is the move into the current swimlane, even if that swimlane was renamed since), or the time the
     * card was created when it never moved.
     */
    public function backfill(): void
    {
        DB::table('cards')->whereNull('swimlane_entered_at')->update([
            'swimlane_entered_at' => DB::raw("COALESCE((SELECT MAX(card_activities.created_at) FROM card_activities WHERE card_activities.card_id = cards.id AND card_activities.type = 'moved'), cards.created_at)"),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cards', function (Blueprint $table) {
            $table->dropColumn('swimlane_entered_at');
        });
    }
};
