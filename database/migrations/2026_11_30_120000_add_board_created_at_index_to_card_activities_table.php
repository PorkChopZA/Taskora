<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. The Boards page counts each board's activity over the last 30 days.
     */
    public function up(): void
    {
        Schema::table('card_activities', function (Blueprint $table) {
            $table->index(['board_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('card_activities', function (Blueprint $table) {
            $table->dropIndex(['board_id', 'created_at']);
        });
    }
};
