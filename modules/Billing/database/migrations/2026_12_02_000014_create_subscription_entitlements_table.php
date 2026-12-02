<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_entitlements', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('subscription_entitlements_ulid_unique');
            $table->char('subscription_id', 26)->comment('subscriptions.ulid');
            $table->char('entitlement_id', 26)->comment('entitlements.ulid');
            $table->string('entitlement_code', 100);
            $table->string('entitlement_type', 20);
            $table->bigInteger('limit_value')->default(0);
            $table->string('limit_mode', 20)->default('HARD');
            $table->string('period', 20)->default('month');
            $table->json('config_snapshot')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->unique(['subscription_id', 'entitlement_code'], 'subscription_entitlements_sub_code_unique');
            $table->index('subscription_id', 'subscription_entitlements_subscription_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_entitlements');
    }
};
