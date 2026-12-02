<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('credit_lots', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('credit_lots_ulid_unique');
            $table->string('lot_no', 64)->unique('credit_lots_no_unique');
            $table->char('wallet_id', 26)->comment('wallets.ulid');
            $table->char('tenant_id', 26);
            $table->char('product_id', 26);
            $table->string('source_type', 24)->comment('RECHARGE/SUBSCRIPTION/GIFT/REFUND/ADJUSTMENT');
            $table->string('source_ref_type', 40)->nullable();
            $table->char('source_ref_id', 26)->nullable();
            $table->string('source_line_key', 64)->default('default');
            $table->bigInteger('granted_credits')->default(0);
            $table->bigInteger('remaining_credits')->default(0)->comment('包含冻结部分');
            $table->bigInteger('frozen_credits')->default(0);
            $table->dateTime('effective_at')->nullable();
            $table->dateTime('expires_at')->nullable()->comment('NULL 表示不过期');
            $table->string('status', 20)->default('ACTIVE')->comment('PENDING/ACTIVE/DEPLETED/EXPIRED/REVOKED');
            $table->json('metadata')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->unique(
                ['wallet_id', 'source_type', 'source_ref_type', 'source_ref_id', 'source_line_key'],
                'credit_lots_source_unique'
            );
            $table->index(['wallet_id', 'status', 'expires_at', 'effective_at'], 'credit_lots_wallet_status_expiry_index');
            $table->index(['tenant_id', 'product_id', 'created_at'], 'credit_lots_tenant_product_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_lots');
    }
};
