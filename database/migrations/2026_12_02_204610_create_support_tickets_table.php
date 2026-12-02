<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Support tickets from a client's people to the platform administrators (ADR-31).
     */
    public function up(): void
    {
        Schema::create('support_tickets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('client_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number')->unique();
            $table->foreignUuid('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subject', 150);
            $table->string('category');
            $table->string('status');
            $table->string('priority')->default('normal');
            $table->foreignUuid('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            // 1 once the person who opened the ticket has seen it as it is now; 0 when someone else changes
            // something they can see. Their Support count is their tickets at 0.
            $table->boolean('opener_seen')->default(true);
            // A client comment no administrator has opened yet.
            $table->boolean('admin_unread')->default(false);
            $table->timestamp('viewed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('last_activity_at');
            $table->timestamps();

            $table->index(['client_id', 'status', 'last_activity_at']);
            $table->index(['status', 'last_activity_at']);
            $table->index(['opened_by', 'opener_seen']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('support_tickets');
    }
};
