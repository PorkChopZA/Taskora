<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Who follows which card, and when each card's open digest window started (ADR-26).
     * Each existing card's creator becomes a follower of it, while they are still a member of its client.
     */
    public function up(): void
    {
        Schema::create('card_followers', function (Blueprint $table) {
            $table->foreignUuid('client_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('card_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['card_id', 'user_id']);
            $table->index(['client_id', 'user_id']);
        });

        Schema::table('cards', function (Blueprint $table) {
            $table->timestamp('follower_digest_since')->nullable();
        });

        $now = now();

        DB::table('card_followers')->insertUsing(
            ['client_id', 'card_id', 'user_id', 'created_at', 'updated_at'],
            DB::table('cards')
                ->join('memberships', function (JoinClause $join): void {
                    $join->on('memberships.client_id', '=', 'cards.client_id')
                        ->on('memberships.user_id', '=', 'cards.created_by');
                })
                ->select(['cards.client_id', 'cards.id', 'cards.created_by'])
                ->selectRaw('? as created_at, ? as updated_at', [$now, $now])
                ->whereNotNull('cards.created_by'),
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cards', function (Blueprint $table) {
            $table->dropColumn('follower_digest_since');
        });

        Schema::dropIfExists('card_followers');
    }
};
