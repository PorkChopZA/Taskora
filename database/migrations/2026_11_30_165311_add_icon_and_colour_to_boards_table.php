<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. A board's icon (App\Enums\BoardIcon) and its colour (one of the label colours, or
     * null for the brand colour).
     */
    public function up(): void
    {
        Schema::table('boards', function (Blueprint $table) {
            $table->string('icon', 40)->default('folder')->after('description');
            $table->string('colour', 20)->nullable()->after('icon');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('boards', function (Blueprint $table) {
            $table->dropColumn(['icon', 'colour']);
        });
    }
};
