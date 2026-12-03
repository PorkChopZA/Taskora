<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Every PayFast notification (ITN) that passed its checks (ADR-33). pf_payment_id is unique,
     * so a notification PayFast sends again is recorded once. No card details are stored.
     */
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('client_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('subscription_id')->constrained()->cascadeOnDelete();
            $table->string('pf_payment_id', 64)->unique();
            $table->string('payment_status', 16);
            $table->integer('amount_gross_cents');
            $table->integer('amount_fee_cents')->nullable();
            $table->timestamp('received_at');
            $table->timestamps();

            $table->index(['client_id', 'received_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
