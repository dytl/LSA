<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('plan_entitlements', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('plan_entitlements_ulid_unique');
            $table->char('plan_id', 26)->comment('plans.ulid');
            $table->char('entitlement_id', 26)->comment('entitlements.ulid');
            $table->bigInteger('limit_value')->default(0);
            $table->string('limit_mode', 20)->default('HARD')->comment('HARD/SOFT');
            $table->string('period', 20)->default('month')->comment('day/month/year/lifetime');
            $table->json('config')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->unique(['plan_id', 'entitlement_id'], 'plan_entitlements_plan_entitlement_unique');
            $table->index('entitlement_id', 'plan_entitlements_entitlement_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_entitlements');
    }
};
