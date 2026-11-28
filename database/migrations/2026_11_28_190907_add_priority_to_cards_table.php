<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Every card has a priority; existing and new cards start at Medium (ADR-20).
     */
    public function up(): void
    {
        Schema::table('cards', function (Blueprint $table) {
            $table->string('priority', 10)->default('medium')->after('title');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cards', function (Blueprint $table) {
            $table->dropColumn('priority');
        });
    }
};
