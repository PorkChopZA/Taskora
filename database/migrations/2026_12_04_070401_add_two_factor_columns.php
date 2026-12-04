<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Two-factor sign-in (ADR-37): each user's authenticator secret and hashed recovery codes
     * (both encrypted), when they confirmed it, and the last code's time step so a code works once. Clients can
     * require it of every member.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->unsignedBigInteger('two_factor_last_used_step')->nullable();
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->boolean('requires_two_factor')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'two_factor_last_used_step']);
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn('requires_two_factor');
        });
    }
};
