<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Which members may see and work on each board (ADR-30). Existing members start with no
     * access, except on the boards they already administer (ADR-17), which a client administrator chose them for.
     */
    public function up(): void
    {
        Schema::create('board_members', function (Blueprint $table) {
            $table->foreignUuid('client_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('board_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['board_id', 'user_id']);
            $table->index(['client_id', 'user_id']);
        });

        DB::table('board_members')->insertUsing(
            ['client_id', 'board_id', 'user_id', 'created_at', 'updated_at'],
            DB::table('board_admins')
                ->select(['client_id', 'board_id', 'user_id'])
                ->selectRaw('CURRENT_TIMESTAMP, CURRENT_TIMESTAMP'),
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('board_members');
    }
};
