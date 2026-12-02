<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('product_user_mappings', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('product_user_mappings_ulid_unique');
            $table->char('product_id', 26)->comment('products.ulid');
            $table->char('tenant_id', 26)->comment('tenants.ulid');
            $table->char('user_id', 26)->comment('users.ulid');
            $table->string('external_user_id', 100);
            $table->unsignedTinyInteger('status')->default(1)->comment('1 启用 2 禁用');
            $table->dateTime('created_at')->nullable();
            $table->unique(['product_id', 'tenant_id', 'user_id'], 'product_user_mappings_product_tenant_user_unique');
            $table->unique(['product_id', 'tenant_id', 'external_user_id'], 'product_user_mappings_product_tenant_external_unique');
            $table->index(['tenant_id', 'product_id'], 'product_user_mappings_tenant_product_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_user_mappings');
    }
};
