<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('subscriptions_ulid_unique');
            $table->string('subscription_no', 64)->unique('subscriptions_no_unique');
            $table->char('tenant_id', 26)->comment('tenants.ulid');
            $table->char('product_id', 26)->comment('products.ulid');
            $table->char('plan_id', 26)->comment('plans.ulid');
            $table->char('plan_price_id', 26)->nullable()->comment('plan_prices.ulid');
            $table->string('status', 20)->default('ACTIVE')->comment('PENDING/ACTIVE/PAUSED/CANCELED/EXPIRED');
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('current_period_start')->nullable();
            $table->dateTime('current_period_end')->nullable();
            $table->dateTime('trial_ends_at')->nullable();
            $table->dateTime('canceled_at')->nullable();
            $table->unsignedTinyInteger('auto_renew')->default(0);
            $table->json('plan_snapshot')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->index(['tenant_id', 'product_id', 'status'], 'subscriptions_tenant_product_status_index');
            $table->index(['product_id', 'status', 'current_period_end'], 'subscriptions_product_status_end_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
