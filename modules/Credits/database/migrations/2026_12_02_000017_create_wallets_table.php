<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('wallets', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('wallets_ulid_unique');
            $table->char('wallet_group_id', 26)->comment('wallet_groups.ulid');
            $table->char('tenant_id', 26);
            $table->char('product_id', 26);
            $table->bigInteger('total_balance')->default(0)->comment('包含冻结部分');
            $table->bigInteger('frozen_balance')->default(0);
            $table->string('status', 20)->default('ACTIVE')->comment('ACTIVE/FROZEN/CLOSED');
            $table->bigInteger('version')->default(0);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->unique('wallet_group_id', 'wallets_group_unique');
            $table->unique(['tenant_id', 'product_id'], 'wallets_tenant_product_unique');
            $table->index(['product_id', 'status'], 'wallets_product_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallets');
    }
};
