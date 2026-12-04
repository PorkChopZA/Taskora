<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Requests for one comment from someone outside the client (ADR-38), and the link from
     * that comment back to its request.
     */
    public function up(): void
    {
        Schema::create('comment_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('client_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('card_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('recipient_email');
            $table->text('reason');
            $table->boolean('show_title')->default(false);
            $table->boolean('show_description')->default(false);
            $table->boolean('show_comments')->default(false);
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('commented_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['card_id', 'created_at']);
        });

        Schema::table('card_comments', function (Blueprint $table) {
            $table->foreignUuid('comment_request_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('card_comments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('comment_request_id');
        });

        Schema::dropIfExists('comment_requests');
    }
};
