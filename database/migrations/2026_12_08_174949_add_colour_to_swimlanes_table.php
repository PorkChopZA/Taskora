<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. A swimlane's header colour (one of the label colours, or null for the plain header).
     */
    public function up(): void
    {
        Schema::table('swimlanes', function (Blueprint $table) {
            $table->string('colour', 20)->nullable()->after('name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('swimlanes', function (Blueprint $table) {
            $table->dropColumn('colour');
        });
    }
};
