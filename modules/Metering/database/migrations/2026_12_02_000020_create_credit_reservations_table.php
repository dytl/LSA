<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('credit_reservations', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('credit_reservations_ulid_unique');
            $table->string('reservation_no', 64)->unique('credit_reservations_no_unique');
            $table->string('request_id', 100);
            $table->char('tenant_id', 26);
            $table->char('product_id', 26);
            $table->char('user_id', 26)->nullable();
            $table->char('wallet_id', 26);
            $table->string('feature_code', 100)->nullable();
            $table->bigInteger('estimated_credits')->default(0);
            $table->bigInteger('initial_reserved_credits')->default(0);
            $table->bigInteger('topup_total_credits')->default(0);
            $table->bigInteger('reserved_credits')->default(0);
            $table->string('status', 24)->default('RESERVED')
                ->comment('RESERVED/AWAITING_TOPUP/SETTLED/RELEASED/EXPIRED/REVIEW_REQUIRED');
            $table->string('idempotency_key', 120);
            $table->json('request_snapshot')->nullable();
            $table->dateTime('expires_at');
            $table->dateTime('settled_at')->nullable();
            $table->dateTime('released_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['product_id', 'tenant_id', 'request_id'], 'credit_reservations_request_unique');
            $table->unique(['product_id', 'tenant_id', 'idempotency_key'], 'credit_reservations_idempotency_unique');
            $table->index(['wallet_id', 'status', 'expires_at'], 'credit_reservations_wallet_status_expiry_index');
            $table->index(['tenant_id', 'product_id', 'created_at'], 'credit_reservations_tenant_product_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_reservations');
    }
};
