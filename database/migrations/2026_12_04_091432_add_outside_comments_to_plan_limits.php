<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations. Outside comment requests become a plan feature (ADR-39). Each plan starts with the same
     * value as its file uploads: off on Free, on for the paid plans. Platform administrators change it on the Plans page.
     */
    public function up(): void
    {
        DB::table('plans')->orderBy('id')->each(function (object $plan): void {
            $limits = json_decode((string) $plan->limits, true) ?: [];
            $limits['outside_comments'] ??= (bool) ($limits['file_uploads'] ?? false);

            DB::table('plans')->where('id', $plan->id)->update(['limits' => json_encode($limits)]);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('plans')->orderBy('id')->each(function (object $plan): void {
            $limits = json_decode((string) $plan->limits, true) ?: [];
            unset($limits['outside_comments']);

            DB::table('plans')->where('id', $plan->id)->update(['limits' => json_encode($limits)]);
        });
    }
};
