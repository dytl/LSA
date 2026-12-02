<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('credit_ledger_entries', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('credit_ledger_ulid_unique');
            $table->string('ledger_no', 64)->unique('credit_ledger_no_unique');
            $table->char('wallet_id', 26);
            $table->char('credit_lot_id', 26)->nullable();
            $table->char('reservation_id', 26)->nullable();
            $table->char('reservation_allocation_id', 26)->nullable();
            $table->char('tenant_id', 26);
            $table->char('product_id', 26);
            $table->string('entry_type', 32);
            $table->bigInteger('balance_delta')->default(0);
            $table->bigInteger('frozen_delta')->default(0);
            $table->bigInteger('balance_after')->default(0);
            $table->bigInteger('frozen_after')->default(0);
            $table->string('business_type', 40)->nullable();
            $table->char('business_id', 26)->nullable();
            $table->string('idempotency_key', 120);
            $table->string('description', 255)->nullable();
            $table->json('metadata')->nullable();
            $table->dateTime('created_at')->nullable();

            $table->unique(['wallet_id', 'idempotency_key'], 'credit_ledger_wallet_idempotency_unique');
            $table->index(['wallet_id', 'created_at'], 'credit_ledger_wallet_time_index');
            $table->index(['credit_lot_id', 'created_at'], 'credit_ledger_lot_time_index');
            $table->index(['tenant_id', 'product_id', 'created_at'], 'credit_ledger_tenant_product_index');
            $table->index(['business_type', 'business_id'], 'credit_ledger_business_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_ledger_entries');
    }
};
