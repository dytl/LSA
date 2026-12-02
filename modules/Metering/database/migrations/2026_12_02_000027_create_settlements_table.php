<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('settlements', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('settlements_ulid_unique');
            $table->string('settlement_no', 64)->unique('settlements_no_unique');
            $table->char('reservation_id', 26)->unique('settlements_reservation_unique');
            $table->char('wallet_id', 26);
            $table->char('tenant_id', 26);
            $table->char('product_id', 26);
            $table->integer('usage_event_count')->default(0);
            $table->bigInteger('total_reserved_credits')->default(0);
            $table->bigInteger('actual_credits')->default(0);
            $table->bigInteger('released_credits')->default(0);
            $table->decimal('model_cost_amount', 20, 10)->default(0);
            $table->char('currency', 3)->default('CNY');
            $table->json('calculation_snapshot')->nullable();
            $table->string('status', 20)->default('SETTLED')->comment('SETTLED/REVERSED/PARTIALLY_REVERSED');
            $table->string('idempotency_key', 120)->unique('settlements_idempotency_unique');
            $table->dateTime('settled_at')->nullable();
            $table->dateTime('created_at')->nullable();

            $table->index(['wallet_id', 'settled_at'], 'settlements_wallet_settled_index');
            $table->index(['tenant_id', 'product_id', 'settled_at'], 'settlements_tenant_product_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settlements');
    }
};
