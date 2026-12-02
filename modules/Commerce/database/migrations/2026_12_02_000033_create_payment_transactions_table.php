<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('payment_transactions_ulid_unique');
            $table->char('order_id', 26);
            $table->string('payment_no', 64)->unique('payment_transactions_no_unique');
            $table->string('provider', 32);
            $table->string('provider_transaction_id', 128)->nullable();
            $table->bigInteger('amount_minor');
            $table->char('currency', 3)->default('CNY');
            $table->string('status', 20)->default('PENDING');
            $table->dateTime('paid_at')->nullable();
            $table->json('callback_data')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['provider', 'provider_transaction_id'], 'payment_transactions_provider_tx_unique');
            $table->index(['order_id', 'status'], 'payment_transactions_order_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_transactions');
    }
};
