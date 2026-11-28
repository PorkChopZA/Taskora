<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Who administers each board (ADR-17). Each board's creator becomes one of its
     * administrators, if they are still a member of its client, so they keep the rights they had.
     */
    public function up(): void
    {
        Schema::create('board_admins', function (Blueprint $table) {
            $table->foreignUuid('client_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('board_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['board_id', 'user_id']);
            $table->index(['client_id', 'user_id']);
        });

        DB::table('board_admins')->insertUsing(
            ['client_id', 'board_id', 'user_id', 'created_at', 'updated_at'],
            DB::table('boards')
                ->select(['boards.client_id', 'boards.id', 'boards.created_by'])
                ->selectRaw('CURRENT_TIMESTAMP, CURRENT_TIMESTAMP')
                ->whereNotNull('boards.created_by')
                ->whereExists(fn (Builder $query) => $query->select(DB::raw(1))
                    ->from('memberships')
                    ->whereColumn('memberships.client_id', 'boards.client_id')
                    ->whereColumn('memberships.user_id', 'boards.created_by')),
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('board_admins');
    }
};
