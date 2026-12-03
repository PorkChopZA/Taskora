<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Which members may open which report (ADR-32). Client administrators may open every report
     * without being listed here.
     */
    public function up(): void
    {
        Schema::create('report_viewers', function (Blueprint $table) {
            $table->foreignUuid('client_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('report', 20);
            $table->timestamps();

            $table->primary(['client_id', 'user_id', 'report']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('report_viewers');
    }
};
