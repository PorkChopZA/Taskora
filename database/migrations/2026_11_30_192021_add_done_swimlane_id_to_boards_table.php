<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Each board's Done swimlane (ADR-29): cards in it are left out of the Overview, My tasks
     * and the Calendar. Existing boards get their one active swimlane named "Done", if they have exactly one.
     */
    public function up(): void
    {
        Schema::table('boards', function (Blueprint $table) {
            $table->foreignUuid('done_swimlane_id')->nullable()->after('colour')->constrained('swimlanes')->nullOnDelete();
        });

        $this->backfill();
    }

    /**
     * Give each board without a Done swimlane its one active swimlane named "Done", if it has exactly one.
     */
    public function backfill(): void
    {
        DB::table('swimlanes')
            ->whereNull('archived_at')
            ->where('name', 'Done')
            ->get(['id', 'board_id'])
            ->groupBy('board_id')
            ->filter(fn ($swimlanes) => $swimlanes->count() === 1)
            ->each(fn ($swimlanes, string $boardId) => DB::table('boards')
                ->where('id', $boardId)
                ->whereNull('done_swimlane_id')
                ->update(['done_swimlane_id' => $swimlanes->first()->id]));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('boards', function (Blueprint $table) {
            $table->dropConstrainedForeignId('done_swimlane_id');
        });
    }
};
