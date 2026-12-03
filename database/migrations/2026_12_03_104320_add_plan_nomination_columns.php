<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. The boards and members a client over its plan's limits keeps (ADR-34), and when a client
     * administrator last chose them. Ignored while the client is within its limits.
     */
    public function up(): void
    {
        Schema::table('boards', function (Blueprint $table) {
            $table->timestamp('kept_at')->nullable();
        });

        Schema::table('memberships', function (Blueprint $table) {
            $table->timestamp('kept_at')->nullable();
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->timestamp('plan_nominated_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('boards', function (Blueprint $table) {
            $table->dropColumn('kept_at');
        });

        Schema::table('memberships', function (Blueprint $table) {
            $table->dropColumn('kept_at');
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn('plan_nominated_at');
        });
    }
};
