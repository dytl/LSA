<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('refunds', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('refunds_ulid_unique');
            $table->string('refund_no', 64)->unique('refunds_no_unique');
            $table->char('order_id', 26);
            $table->char('payment_transaction_id', 26);
            $table->bigInteger('amount_minor');
            $table->string('reason', 255)->nullable();
            $table->string('status', 20)->default('PENDING');
            $table->string('provider_refund_id', 128)->nullable();
            $table->bigInteger('credit_reversed')->default(0);
            $table->string('operator_type', 20)->nullable();
            $table->string('operator_id', 64)->nullable();
            $table->string('idempotency_key', 120)->nullable();
            $table->json('metadata')->nullable();
            $table->dateTime('refunded_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index(['order_id', 'status'], 'refunds_order_status_index');
            $table->unique('idempotency_key', 'refunds_idempotency_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
    }
};
