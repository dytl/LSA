<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('orders_ulid_unique');
            $table->string('order_no', 64)->unique('orders_no_unique');
            $table->char('tenant_id', 26);
            $table->char('product_id', 26);
            $table->string('order_type', 32)->comment('NEW/RENEW/UPGRADE/RECHARGE');
            $table->bigInteger('total_amount_minor');
            $table->bigInteger('discount_amount_minor')->default(0);
            $table->bigInteger('payable_amount_minor');
            $table->char('currency', 3)->default('CNY');
            $table->string('status', 20)->default('PENDING_PAYMENT');
            $table->string('idempotency_key', 100);
            $table->json('request_snapshot')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('fulfilled_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['tenant_id', 'idempotency_key'], 'orders_idempotency_unique');
            $table->index(['tenant_id', 'status', 'created_at'], 'orders_tenant_status_index');
            $table->index(['product_id', 'status'], 'orders_product_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
