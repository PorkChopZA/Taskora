<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations. The four plans (ADR-33). Limits live in plans.limits so platform administrators can change
     * them on the Plans page. Paid plans start inactive with no price: checkout stays off until an administrator sets
     * their prices and makes them active.
     */
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 32)->unique();
            $table->string('name', 64);
            $table->unsignedInteger('price_monthly_cents')->default(0);
            $table->unsignedInteger('price_yearly_cents')->default(0);
            $table->unsignedInteger('price_per_member_monthly_cents')->default(0);
            $table->unsignedInteger('price_per_member_yearly_cents')->default(0);
            $table->unsignedSmallInteger('included_members')->default(1);
            $table->char('currency', 3)->default('ZAR');
            $table->boolean('prices_include_vat')->default(false);
            $table->json('limits');
            $table->boolean('is_active')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        foreach (self::plans() as $index => $plan) {
            DB::table('plans')->insert([
                'id' => (string) Str::uuid(),
                'code' => $plan['code'],
                'name' => $plan['name'],
                'included_members' => $plan['included_members'],
                'limits' => json_encode($plan['limits']),
                'is_active' => $plan['code'] === 'free',
                'sort_order' => $index + 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * The plans as Charl described them on 2026-12-03. A null limit means unlimited.
     *
     * @return list<array{code: string, name: string, included_members: int, limits: array<string, mixed>}>
     */
    public static function plans(): array
    {
        return [
            ['code' => 'free', 'name' => 'Free', 'included_members' => 1, 'limits' => [
                'max_boards' => 1, 'max_members' => 1, 'file_uploads' => false, 'calendar' => false, 'team_calendar' => false, 'reports' => 'basic', 'api' => false,
            ]],
            ['code' => 'standard', 'name' => 'Standard', 'included_members' => 1, 'limits' => [
                'max_boards' => 3, 'max_members' => 1, 'file_uploads' => true, 'calendar' => true, 'team_calendar' => false, 'reports' => 'basic', 'api' => false,
            ]],
            ['code' => 'pro', 'name' => 'Pro', 'included_members' => 1, 'limits' => [
                'max_boards' => 5, 'max_members' => 1, 'file_uploads' => true, 'calendar' => true, 'team_calendar' => false, 'reports' => 'advanced', 'api' => false,
            ]],
            ['code' => 'team', 'name' => 'Team', 'included_members' => 3, 'limits' => [
                'max_boards' => null, 'max_members' => null, 'file_uploads' => true, 'calendar' => true, 'team_calendar' => true, 'reports' => 'custom', 'api' => true,
            ]],
        ];
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};
